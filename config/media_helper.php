<?php
/**
 * Helper Upload & Kompresi Gambar Otomatis Menggunakan PHP GD.
 * Mengubah lebar maksimum ke 500px dengan kualitas 75% agar hemat penyimpanan server.
 */

if (!function_exists('app_compress_save_image')) {
    /**
     * Kompres dan simpan file upload gambar (maksimal lebar $maxWidth px, kualitas $quality%).
     */
    function app_compress_save_image(string $tmpFile, string $destPath, int $maxWidth = 500, int $quality = 75): bool
    {
        if ($tmpFile === '' || !is_file($tmpFile)) {
            return false;
        }

        $destDir = dirname($destPath);
        if (!is_dir($destDir)) {
            @mkdir($destDir, 0775, true);
        }

        $ext = strtolower(pathinfo($destPath, PATHINFO_EXTENSION));
        /* SVG atau lingkungan tanpa ekstensi GD -> salin langsung */
        if ($ext === 'svg' || !function_exists('imagecreatetruecolor')) {
            if (@move_uploaded_file($tmpFile, $destPath)) {
                return true;
            }
            return @copy($tmpFile, $destPath);
        }

        $info = @getimagesize($tmpFile);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return @move_uploaded_file($tmpFile, $destPath) || @copy($tmpFile, $destPath);
        }

        $srcW = (int)$info[0];
        $srcH = (int)$info[1];
        $type = (int)$info[2];

        $srcImg = null;
        if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
            $srcImg = @imagecreatefromjpeg($tmpFile);
            if ($srcImg && function_exists('exif_read_data')) {
                $exif = @exif_read_data($tmpFile);
                $ort = (int)($exif['Orientation'] ?? 1);
                if ($ort === 3 && function_exists('imagerotate')) {
                    $rot = @imagerotate($srcImg, 180, 0);
                    if ($rot) { @imagedestroy($srcImg); $srcImg = $rot; }
                } elseif ($ort === 6 && function_exists('imagerotate')) {
                    $rot = @imagerotate($srcImg, -90, 0);
                    if ($rot) { @imagedestroy($srcImg); $srcImg = $rot; $tmp = $srcW; $srcW = $srcH; $srcH = $tmp; }
                } elseif ($ort === 8 && function_exists('imagerotate')) {
                    $rot = @imagerotate($srcImg, 90, 0);
                    if ($rot) { @imagedestroy($srcImg); $srcImg = $rot; $tmp = $srcW; $srcW = $srcH; $srcH = $tmp; }
                }
            }
        } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
            $srcImg = @imagecreatefrompng($tmpFile);
        } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
            $srcImg = @imagecreatefromwebp($tmpFile);
        } elseif ($type === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
            $srcImg = @imagecreatefromgif($tmpFile);
        }

        if (!$srcImg) {
            return @move_uploaded_file($tmpFile, $destPath) || @copy($tmpFile, $destPath);
        }

        if ($srcW > $maxWidth && $maxWidth > 0) {
            $dstW = $maxWidth;
            $dstH = max(1, (int)round($srcH * ($maxWidth / $srcW)));
        } else {
            $dstW = $srcW;
            $dstH = $srcH;
        }

        $dstImg = @imagecreatetruecolor($dstW, $dstH);
        if (!$dstImg) {
            @imagedestroy($srcImg);
            return @move_uploaded_file($tmpFile, $destPath) || @copy($tmpFile, $destPath);
        }

        $isTransparentTarget = in_array($ext, ['png', 'webp', 'gif'], true);
        if ($isTransparentTarget) {
            @imagealphablending($dstImg, false);
            @imagesavealpha($dstImg, true);
            $trans = @imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
            if ($trans !== false) {
                @imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $trans);
            }
        } else {
            $white = @imagecolorallocate($dstImg, 255, 255, 255);
            if ($white !== false) {
                @imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $white);
            }
        }

        @imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        $saved = false;
        $quality = max(10, min(100, $quality));
        if ($ext === 'png' && function_exists('imagepng')) {
            /* Skala kompresi PNG GD: 0 (tanpa kompresi) .. 9 (terkecil) */
            $pngLevel = (int)round((100 - $quality) / 10);
            $pngLevel = max(0, min(9, $pngLevel));
            $saved = @imagepng($dstImg, $destPath, $pngLevel);
        } elseif ($ext === 'webp' && function_exists('imagewebp')) {
            $saved = @imagewebp($dstImg, $destPath, $quality);
        } elseif (function_exists('imagejpeg')) {
            @imageinterlace($dstImg, true);
            $saved = @imagejpeg($dstImg, $destPath, $quality);
        }

        @imagedestroy($srcImg);
        @imagedestroy($dstImg);

        if ($saved && is_file($destPath) && filesize($destPath) > 0) {
            return true;
        }
        return @move_uploaded_file($tmpFile, $destPath) || @copy($tmpFile, $destPath);
    }
}
