<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metode harus POST.']);
    exit;
}

$sentCsrf = (string)($_POST['csrf_token'] ?? '');
$realCsrf = (string)($_SESSION['sv_csrf_token'] ?? '');
if ($sentCsrf === '' || $realCsrf === '' || !hash_equals($realCsrf, $sentCsrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sesi keamanan kedaluwarsa, silakan muat ulang halaman.']);
    exit;
}

if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

function sv_json_fail(string $msg, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!extension_loaded('curl')) {
    sv_json_fail('Ekstensi cURL PHP belum aktif di server.', 500);
}

if (empty($_FILES['audio']['tmp_name']) || !is_uploaded_file($_FILES['audio']['tmp_name'])) {
    sv_json_fail('File audio tidak diterima server.');
}

$audioTmp = (string)$_FILES['audio']['tmp_name'];
$audioSize = (int)($_FILES['audio']['size'] ?? 0);
if ($audioSize < 64 || $audioSize > 18 * 1024 * 1024) {
    sv_json_fail('Ukuran potongan audio harus antara 64 byte sampai 18 MB.');
}

$audioMime = trim((string)($_POST['mime_type'] ?? 'audio/wav'));
if (!in_array($audioMime, ['audio/wav', 'audio/wave', 'audio/x-wav', 'audio/webm', 'audio/mp3', 'audio/mpeg', 'audio/ogg'], true)) {
    $audioMime = 'audio/wav';
}

$lang = trim((string)($_POST['lang'] ?? 'id-ID'));
$langLabel = 'Bahasa Indonesia';
if ($lang === 'en-US') {
    $langLabel = 'English';
} elseif ($lang === 'jv-ID') {
    $langLabel = 'Bahasa Jawa / Indonesia';
} elseif ($lang === 'su-ID') {
    $langLabel = 'Bahasa Sunda / Indonesia';
}

$maxWords = max(3, min(12, (int)($_POST['max_words'] ?? 6)));
$durationSec = max(0.2, min(1200.0, (float)($_POST['duration'] ?? 10.0)));
$providerPref = strtolower(trim((string)($_POST['provider'] ?? 'auto')));
$userApiKey = trim((string)($_POST['api_key'] ?? ''));

$serverGeminiKey = getenv('GEMINI_API_KEY') ?: '';
$serverOpenAiKey = getenv('OPENAI_API_KEY') ?: '';

$capCfgFile = dirname(__DIR__, 2) . '/config/ai_captions.php';
if (is_file($capCfgFile)) {
    $cfg = @include $capCfgFile;
    if (is_array($cfg)) {
        if ($serverGeminiKey === '' && !empty($cfg['gemini_api_key'])) {
            $serverGeminiKey = trim((string)$cfg['gemini_api_key']);
        }
        if ($serverOpenAiKey === '' && !empty($cfg['openai_api_key'])) {
            $serverOpenAiKey = trim((string)$cfg['openai_api_key']);
        }
    }
}

$rppCfgFile = dirname(__DIR__, 2) . '/config/ai_rpp.php';
if ($serverOpenAiKey === '' && is_file($rppCfgFile)) {
    $rppCfg = @include $rppCfgFile;
    if (is_array($rppCfg) && !empty($rppCfg['openai_api_key'])) {
        $serverOpenAiKey = trim((string)$rppCfg['openai_api_key']);
    }
}

$provider = $providerPref;
$apiKey = '';
if ($userApiKey !== '') {
    $apiKey = $userApiKey;
    if ($provider === 'auto') {
        $provider = (stripos($userApiKey, 'sk-') === 0) ? 'openai' : 'gemini';
    }
} else {
    if ($provider === 'openai') {
        $apiKey = $serverOpenAiKey;
    } elseif ($provider === 'gemini') {
        $apiKey = $serverGeminiKey;
    } else {
        if ($serverGeminiKey !== '') {
            $provider = 'gemini';
            $apiKey = $serverGeminiKey;
        } elseif ($serverOpenAiKey !== '') {
            $provider = 'openai';
            $apiKey = $serverOpenAiKey;
        }
    }
}

if ($apiKey === '') {
    sv_json_fail('API Key AI belum diisi. Anda bisa masukkan Gemini API Key / OpenAI Key pada kolom AI, atau gunakan metode Deteksi Suara / Auto-Dengar gratis.', 400);
}

function sv_split_caption_cues(float $start, float $end, string $text, int $maxWords): array
{
    $clean = trim((string)preg_replace('/\s+/u', ' ', $text));
    if ($clean === '') {
        return [];
    }
    $words = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
    if (!$words || count($words) <= $maxWords) {
        return [[
            'start' => round(max(0.0, $start), 2),
            'end'   => round(max($start + 0.35, $end), 2),
            'text'  => $clean,
        ]];
    }

    $chunks = array_chunk($words, $maxWords);
    $totalWords = count($words);
    $dur = max(0.4, $end - $start);
    $cursor = $start;
    $out = [];
    foreach ($chunks as $idx => $part) {
        $frac = count($part) / $totalWords;
        $partDur = max(0.35, $dur * $frac);
        $partEnd = ($idx === count($chunks) - 1) ? max($cursor + 0.35, $end) : ($cursor + $partDur);
        $out[] = [
            'start' => round($cursor, 2),
            'end'   => round($partEnd, 2),
            'text'  => implode(' ', $part),
        ];
        $cursor = $partEnd;
    }
    return $out;
}

function sv_parse_gemini_cues(string $rawText, float $durationSec, int $maxWords): array
{
    $txt = trim($rawText);
    if (preg_match('/```(?:json)?\s*(\[[\s\S]*\])\s*```/i', $txt, $m)) {
        $txt = $m[1];
    } elseif (preg_match('/(\[[\s\S]*\])/', $txt, $m)) {
        $txt = $m[1];
    }
    $decoded = json_decode($txt, true);
    $cues = [];
    if (is_array($decoded)) {
        foreach ($decoded as $item) {
            if (!is_array($item)) continue;
            $t = trim((string)($item['text'] ?? ''));
            if ($t === '') continue;
            $s = max(0.0, (float)($item['start'] ?? 0.0));
            $e = (float)($item['end'] ?? ($s + 2.0));
            if ($e <= $s) $e = $s + 1.5;
            if ($durationSec > 0.3 && $s < $durationSec) {
                $e = min($durationSec, $e);
            }
            foreach (sv_split_caption_cues($s, $e, $t, $maxWords) as $sub) {
                $cues[] = $sub;
            }
        }
    } elseif ($txt !== '') {
        foreach (sv_split_caption_cues(0.0, max(1.0, $durationSec), strip_tags($txt), $maxWords) as $sub) {
            $cues[] = $sub;
        }
    }
    return $cues;
}

if ($provider === 'openai') {
    $cfile = new CURLFile($audioTmp, $audioMime, 'audio.wav');
    $fields = [
        'file'                    => $cfile,
        'model'                   => 'whisper-1',
        'response_format'         => 'verbose_json',
        'timestamp_granularities' => ['segment'],
    ];
    if ($lang === 'id-ID') {
        $fields['language'] = 'id';
    } elseif ($lang === 'en-US') {
        $fields['language'] = 'en';
    }

    $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $apiKey],
        CURLOPT_POSTFIELDS     => $fields,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        $errJson = is_string($raw) ? json_decode($raw, true) : null;
        $detail = is_array($errJson) ? (string)($errJson['error']['message'] ?? '') : '';
        sv_json_fail('Transkrip OpenAI gagal (' . $httpCode . '): ' . ($detail ?: $curlErr ?: 'Periksa API Key.'), 502);
    }

    $data = json_decode((string)$raw, true);
    $cues = [];
    if (!empty($data['segments']) && is_array($data['segments'])) {
        foreach ($data['segments'] as $seg) {
            if (!is_array($seg)) continue;
            $s = max(0.0, (float)($seg['start'] ?? 0));
            $e = max($s + 0.35, (float)($seg['end'] ?? ($s + 1.5)));
            $t = trim((string)($seg['text'] ?? ''));
            foreach (sv_split_caption_cues($s, $e, $t, $maxWords) as $sub) {
                $cues[] = $sub;
            }
        }
    } elseif (!empty($data['text'])) {
        foreach (sv_split_caption_cues(0.0, max(1.0, $durationSec), (string)$data['text'], $maxWords) as $sub) {
            $cues[] = $sub;
        }
    }

    echo json_encode(['ok' => true, 'provider' => 'openai', 'captions' => $cues], JSON_UNESCAPED_UNICODE);
    exit;
}

// Default: Gemini API (Interactions API + fallback generateContent)
$audioBytes = file_get_contents($audioTmp);
if ($audioBytes === false || $audioBytes === '') {
    sv_json_fail('Gagal membaca file audio sementara.', 500);
}
$audioB64 = base64_encode($audioBytes);

$prompt = "Transkrip audio ucapan berikut ke dalam {$langLabel} dengan akurat.\n"
    . "Durasi total audio adalah sekitar " . round($durationSec, 2) . " detik.\n"
    . "Kembalikan HANYA JSON array murni tanpa penjelasan atau markdown, format:\n"
    . "[{\"start\": 0.0, \"end\": 2.4, \"text\": \"potongan kalimat pendek\"}]\n"
    . "Aturan:\n"
    . "- Pecah tiap item maksimal sekitar {$maxWords} kata agar nyaman dibaca sebagai subtitle video.\n"
    . "- Gunakan angka detik desimal akurat sesuai ucapan terdengar.\n"
    . "- Jika tidak ada ucapan terdengar (hanya musik/hening), kembalikan [].";

$callGeminiInteractions = static function (string $model) use ($apiKey, $prompt, $audioB64, $audioMime): array {
    $payload = json_encode([
        'model' => $model,
        'input' => [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'audio', 'data' => $audioB64, 'mime_type' => $audioMime],
        ],
    ]);
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/interactions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
            'Api-Revision: 2026-05-20',
        ],
        CURLOPT_POSTFIELDS     => $payload,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'raw' => $raw, 'err' => $err];
};

$res = $callGeminiInteractions('gemini-4-hydrogen');
$outText = '';

if ($res['raw'] !== false && $res['code'] >= 200 && $res['code'] < 300) {
    $dec = json_decode((string)$res['raw'], true);
    if (is_array($dec)) {
        if (!empty($dec['output_text'])) {
            $outText = (string)$dec['output_text'];
        } elseif (!empty($dec['outputs']) && is_array($dec['outputs'])) {
            foreach ($dec['outputs'] as $outItem) {
                if (is_array($outItem) && !empty($outItem['text'])) {
                    $outText .= (string)$outItem['text'];
                }
            }
        }
    }
} else {
    // Fallback untuk API Key/model klasik generateContent
    $payloadLegacy = json_encode([
        'contents' => [[
            'parts' => [
                ['text' => $prompt],
                ['inlineData' => ['mimeType' => $audioMime, 'data' => $audioB64]],
            ],
        ]],
    ]);
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS     => $payloadLegacy,
    ]);
    $raw2 = curl_exec($ch);
    $code2 = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err2 = curl_error($ch);
    curl_close($ch);

    if ($raw2 === false || $code2 < 200 || $code2 >= 300) {
        $errJson = is_string($raw2) ? json_decode($raw2, true) : null;
        $detail = is_array($errJson) ? (string)($errJson['error']['message'] ?? '') : '';
        sv_json_fail('Transkrip Gemini gagal (' . ($code2 ?: $res['code']) . '): ' . ($detail ?: $err2 ?: $res['err'] ?: 'Periksa API Key Gemini.'), 502);
    }
    $dec2 = json_decode((string)$raw2, true);
    if (!empty($dec2['candidates'][0]['content']['parts'][0]['text'])) {
        $outText = (string)$dec2['candidates'][0]['content']['parts'][0]['text'];
    }
}

$cues = sv_parse_gemini_cues($outText, $durationSec, $maxWords);
echo json_encode(['ok' => true, 'provider' => 'gemini', 'captions' => $cues], JSON_UNESCAPED_UNICODE);
