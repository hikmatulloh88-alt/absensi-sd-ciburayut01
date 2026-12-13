<?php
/**
 * Menghasilkan skrip Sinkron 1-Klik (.bat + PowerShell bawaan Windows) untuk dijalankan
 * di laptop/server Operator tempat Aplikasi Dapodik lokal terpasang.
 */

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/dapodik_ws.php';

$schoolId = function_exists('current_school_id') ? current_school_id() : 1;
$cfg = dapodik_ws_get_config($koneksi, $schoolId);

$npsn = trim((string)($cfg['npsn'] ?? ''));
$dapoUrl = rtrim(trim((string)($cfg['url_dapodik'] ?? 'http://localhost:5774')), '/');
$dapoToken = trim((string)($cfg['dapodik_token'] ?? ''));
$ingestToken = trim((string)($cfg['sicibu_ingest_token'] ?? ''));

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/absensi_sd/modules/dapodik_ws')), '/');
$ingestUrl = $scheme . '://' . $host . $scriptDir . '/ingest.php';

$configJson = json_encode([
    'npsn'          => $npsn,
    'dapodik_url'   => $dapoUrl,
    'dapodik_token' => $dapoToken,
    'ingest_url'    => $ingestUrl,
    'sicibu_token'  => $ingestToken,
    'nama_koneksi'  => (string)($cfg['nama_koneksi'] ?? 'SICIBU'),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$cfgB64 = base64_encode((string)$configJson);

$psTemplate = <<<'POWERSHELL'
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12 -bor [Net.SecurityProtocolType]::Tls11 -bor [Net.SecurityProtocolType]::Tls

try {
    $cfgJson = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String('__CFG_B64__'))
    $cfg = $cfgJson | ConvertFrom-Json

    Write-Host '============================================================' -ForegroundColor Cyan
    Write-Host '   SINKRON WEB SERVICE DAPODIK -> SICIBU (READ-ONLY)        ' -ForegroundColor Cyan
    Write-Host '============================================================' -ForegroundColor Cyan
    Write-Host ("Nama Koneksi : " + $cfg.nama_koneksi)
    Write-Host ("NPSN         : " + $cfg.npsn)
    Write-Host ("URL Dapodik  : " + $cfg.dapodik_url)
    Write-Host ("Server SICIBU: " + $cfg.ingest_url)
    Write-Host ''

    if ([string]::IsNullOrWhiteSpace($cfg.npsn)) {
        throw 'NPSN belum diisi di menu Web Service Dapodik SICIBU.'
    }
    if ([string]::IsNullOrWhiteSpace($cfg.dapodik_token)) {
        throw 'Token Web Service Dapodik belum diisi di SICIBU. Salin dari Dapodik -> Pengaturan -> Web Service.'
    }

    $sicibuHeaders = @{
        'X-SICIBU-Token' = $cfg.sicibu_token
        'Authorization'  = ('Bearer ' + $cfg.sicibu_token)
        'Content-Type'   = 'application/json; charset=utf-8'
    }

    Write-Host '[1/5] Menguji koneksi ke server SICIBU...' -ForegroundColor Yellow
    $pingPayload = @{ action = 'ping'; npsn = $cfg.npsn } | ConvertTo-Json -Compress
    $pingBytes = [System.Text.Encoding]::UTF8.GetBytes($pingPayload)
    $pingRes = Invoke-RestMethod -Uri $cfg.ingest_url -Method Post -Headers $sicibuHeaders -Body $pingBytes -TimeoutSec 25
    if (-not $pingRes.ok) {
        throw ("SICIBU menolak koneksi: " + $pingRes.error)
    }
    Write-Host '      OK! Terhubung ke server SICIBU.' -ForegroundColor Green

    $dapoHeaders = @{
        'Authorization' = ('Bearer ' + $cfg.dapodik_token)
        'Accept'        = 'application/json'
    }

    function Get-DapodikRows([string]$endpoint, [bool]$optional = $false) {
        $url = $cfg.dapodik_url.TrimEnd('/') + '/WebService/' + $endpoint + '?npsn=' + [uri]::EscapeDataString($cfg.npsn)
        try {
            $resp = Invoke-RestMethod -Uri $url -Method Get -Headers $dapoHeaders -TimeoutSec 35
            if ($null -ne $resp.success -and $resp.success -eq $false) {
                $dMsg = if ($resp.message) { $resp.message } else { 'Permintaan ditolak Dapodik.' }
                throw $dMsg
            }
            if ($null -ne $resp.rows) { return @($resp.rows) }
            if ($null -ne $resp.results) { return @($resp.results) }
            if ($resp -is [System.Array]) { return @($resp) }
            if ($null -ne $resp) { return @($resp) }
            return @()
        } catch {
            if ($optional) { return $null }
            throw ("Gagal tarik " + $endpoint + " dari Dapodik: " + $_.Exception.Message)
        }
    }

    Write-Host '[2/5] Menarik profil sekolah dari Dapodik (getSekolah)...' -ForegroundColor Yellow
    $sekolahRows = Get-DapodikRows 'getSekolah' $false
    Write-Host ("      Ditemukan: " + $sekolahRows.Count + " data sekolah.") -ForegroundColor Green

    Write-Host '[3/5] Menarik data Guru & PTK (getGtk / getPTK)...' -ForegroundColor Yellow
    $gtkRows = Get-DapodikRows 'getGtk' $true
    if ($null -eq $gtkRows) {
        $gtkRows = Get-DapodikRows 'getPTK' $false
    }
    Write-Host ("      Ditemukan: " + $gtkRows.Count + " data Guru/PTK.") -ForegroundColor Green

    Write-Host '[4/5] Menarik Rombel & Peserta Didik...' -ForegroundColor Yellow
    $rombelRows = Get-DapodikRows 'getRombonganBelajar' $false
    $siswaRows  = Get-DapodikRows 'getPesertaDidik' $false
    Write-Host ("      Ditemukan: " + $rombelRows.Count + " rombel, " + $siswaRows.Count + " peserta didik.") -ForegroundColor Green

    Write-Host '[5/5] Mengirim data terenkripsi HTTPS ke SICIBU...' -ForegroundColor Yellow
    $bundle = @{
        action        = 'sync'
        endpoint      = 'all'
        npsn          = $cfg.npsn
        sekolah       = @($sekolahRows)
        gtk           = @($gtkRows)
        rombel        = @($rombelRows)
        peserta_didik = @($siswaRows)
    }
    $jsonPayload = $bundle | ConvertTo-Json -Depth 12 -Compress
    $jsonBytes = [System.Text.Encoding]::UTF8.GetBytes($jsonPayload)
    $syncRes = Invoke-RestMethod -Uri $cfg.ingest_url -Method Post -Headers $sicibuHeaders -Body $jsonBytes -TimeoutSec 90
    Write-Host ''
    if ($syncRes.ok) {
        Write-Host '============================================================' -ForegroundColor Green
        Write-Host '   SINKRONISASI DAPODIK -> SICIBU BERHASIL!' -ForegroundColor Green
        Write-Host '============================================================' -ForegroundColor Green
        Write-Host ("Ringkasan: " + $syncRes.summary) -ForegroundColor Cyan
        exit 0
    } else {
        throw ($syncRes.error)
    }
} catch {
    Write-Host ''
    Write-Host ("[GAGAL] " + $_.Exception.Message) -ForegroundColor Red
    exit 1
}
POWERSHELL;

$psScript = str_replace('__CFG_B64__', $cfgB64, $psTemplate);

$batHeader = implode("\r\n", [
    '@echo off',
    'chcp 65001 >nul 2>nul',
    'title Sinkron Web Service Dapodik ke SICIBU',
    'set "SICIBU_BAT=%~f0"',
    'set "PS_EXE="',
    'if exist "%SystemRoot%\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" set "PS_EXE=%SystemRoot%\\System32\\WindowsPowerShell\\v1.0\\powershell.exe"',
    'if not defined PS_EXE if exist "%SystemRoot%\\Sysnative\\WindowsPowerShell\\v1.0\\powershell.exe" set "PS_EXE=%SystemRoot%\\Sysnative\\WindowsPowerShell\\v1.0\\powershell.exe"',
    'if not defined PS_EXE if exist "C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe" set "PS_EXE=C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe"',
    'if not defined PS_EXE if exist "%ProgramFiles%\\PowerShell\\7\\pwsh.exe" set "PS_EXE=%ProgramFiles%\\PowerShell\\7\\pwsh.exe"',
    'if not defined PS_EXE set "PS_EXE=powershell"',
    'echo Memulai Sinkronisasi Web Service Dapodik ke SICIBU...',
    'echo.',
    '"%PS_EXE%" -NoProfile -ExecutionPolicy Bypass -Command "$lines=[IO.File]::ReadAllLines($env:SICIBU_BAT,[Text.Encoding]::UTF8); $idx=[Array]::IndexOf($lines,\'###PS_START###\'); if($idx -ge 0){ $code=($lines[($idx+1)..($lines.Length-1)] -join [Environment]::NewLine); & ([ScriptBlock]::Create($code)) }"',
    'if %errorlevel% neq 0 (',
    '  echo.',
    '  echo [PERHATIAN] Sinkronisasi belum berhasil. Pastikan aplikasi Dapodik terbuka dan Token Web Service sesuai.',
    ')',
    'echo.',
    'pause',
    'exit /b %errorlevel%',
    '',
    '###PS_START###',
]) . "\r\n";

$batContent = $batHeader . str_replace(["\r\n", "\r", "\n"], "\r\n", $psScript) . "\r\n";

$safeNpsn = preg_replace('/[^0-9A-Za-z_-]/', '', $npsn ?: 'sekolah');
$filename = 'Sinkron_Dapodik_SICIBU_' . $safeNpsn . '.bat';

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($batContent));
header('X-Content-Type-Options: nosniff');
echo $batContent;
exit;
