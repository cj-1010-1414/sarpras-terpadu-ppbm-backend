<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Http\FileUpload;

final class AvatarStorage
{
    public const MAX_BYTES = 200 * 1024;             // 200 KB final limit
    public const MAX_RAW_UPLOAD_BYTES = 2 * 1024 * 1024; // 5 MB safety ceiling before resizing
    private const MAX_DIMENSION_PX = 6000;           // Prevents RAM exhaustion on shared hosting
    private const UPLOAD_SUBDIR = 'uploads/avatars';

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private string $wwwDir,
    ) {}

    /**
     * Saves the uploaded avatar and returns its relative path under www/ (e.g. "uploads/avatars/abc.jpg").
     * Throws \RuntimeException with a user-facing Indonesian message on failure.
     */
    public function save(FileUpload $upload): string
    {
        if (!$upload->isOk()) {
            throw new \RuntimeException('Upload foto gagal. Pastikan ukuran file tidak melebihi batas server.');
        }

        if ($upload->getSize() > self::MAX_RAW_UPLOAD_BYTES) {
            throw new \RuntimeException('Ukuran file terlalu besar (maksimal 2 MB sebelum diproses server).');
        }

        $tmpPath = $upload->getTemporaryFile();
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);

        if (!isset(self::ALLOWED_MIMES[$mime])) {
            throw new \RuntimeException('Format foto harus JPG, PNG, atau WebP.');
        }

        $imageInfo = @getimagesize($tmpPath);
        if (
            $imageInfo === false
            || $imageInfo[0] <= 0
            || $imageInfo[1] <= 0
            || max($imageInfo[0], $imageInfo[1]) > self::MAX_DIMENSION_PX
        ) {
            throw new \RuntimeException('File gambar tidak valid atau resolusi terlalu besar.');
        }

        $targetDir = $this->wwwDir . '/' . self::UPLOAD_SUBDIR;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Folder penyimpanan foto gagal dibuat di server.');
        }

        // Branch 1: Resize & compress on server via GD
        if ($this->canResizeWithGd($mime)) {
            $binary = $this->resizeToJpegUnderLimit($tmpPath, $mime);
            $filename = bin2hex(random_bytes(16)) . '.jpg';
            $targetPath = $targetDir . '/' . $filename;

            if (file_put_contents($targetPath, $binary) === false) {
                throw new \RuntimeException('Gagal menyimpan hasil resize foto ke server.');
            }

            return self::UPLOAD_SUBDIR . '/' . $filename;
        }

        // Branch 2: Fallback when GD is unavailable on shared hosting
        if ($upload->getSize() > self::MAX_BYTES) {
            throw new \RuntimeException(
                'Server tidak mendukung resize gambar otomatis. Silakan perkecil ukuran foto hingga maksimal 200 KB.'
            );
        }

        $ext = self::ALLOWED_MIMES[$mime];
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $upload->move($targetDir . '/' . $filename);

        return self::UPLOAD_SUBDIR . '/' . $filename;
    }

    public function delete(?string $relativePath): void
    {
        if (
            $relativePath === null
            || !str_starts_with($relativePath, self::UPLOAD_SUBDIR . '/')
            || str_contains($relativePath, '..')
        ) {
            return;
        }

        $fullPath = $this->wwwDir . '/' . $relativePath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function canResizeWithGd(string $mime): bool
    {
        if (
            !extension_loaded('gd')
            || !function_exists('imagecreatetruecolor')
            || !function_exists('imagecopyresampled')
            || !function_exists('imagejpeg')
        ) {
            return false;
        }

        return match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg'),
            'image/png' => function_exists('imagecreatefrompng'),
            'image/webp' => function_exists('imagecreatefromwebp'),
            default => false,
        };
    }

    private function resizeToJpegUnderLimit(string $tmpPath, string $mime): string
    {
        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png' => @imagecreatefrompng($tmpPath),
            'image/webp' => @imagecreatefromwebp($tmpPath),
            default => false,
        };

        if (!$source) {
            throw new \RuntimeException('File gambar rusak atau tidak dapat dibaca oleh server.');
        }

        if ($mime === 'image/jpeg') {
            $source = $this->applyExifOrientation($source, $tmpPath);
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $cropSize = min($srcW, $srcH);
        $srcX = intdiv($srcW - $cropSize, 2);
        $srcY = intdiv($srcH - $cropSize, 2);

        // Progressively step down resolution and quality until <= 200 KB
        foreach ([400, 320, 256] as $dim) {
            $canvas = imagecreatetruecolor($dim, $dim);
            if (!$canvas) {
                continue;
            }

            // Fill background white so transparent PNG/WebP don't turn black
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, $dim, $dim, $cropSize, $cropSize);

            foreach ([85, 78, 70, 62, 54, 46] as $quality) {
                ob_start();
                $ok = imagejpeg($canvas, null, $quality);
                $binary = ob_get_clean();

                if ($ok && $binary !== false && strlen($binary) <= self::MAX_BYTES) {
                    return $binary;
                }
            }
        }

        throw new \RuntimeException('Foto gagal diperkecil di bawah 200 KB. Silakan pilih foto lain.');
    }

    private function applyExifOrientation(\GdImage $image, string $tmpPath): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($tmpPath);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        return $rotated !== false ? $rotated : $image;
    }
}
