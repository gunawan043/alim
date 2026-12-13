<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Normalisasi gambar slider Beranda mobile.
 *
 * Aturan wajib: rasio 150:61 (bukan 4:5 seperti banner pengumuman), minimum
 * 600×244 px, output selalu 1200×488. Format simpan: WebP (fallback JPEG).
 */
class SliderImageService
{
    public const WIDTH = 1200;

    public const HEIGHT = 488;

    public const RATIO = 150 / 61; // ≈ 2.4590

    public const MIN_WIDTH = 600;

    public const MIN_HEIGHT = 244;

    public function store(UploadedFile $file, string $folder = 'sliders', string $field = 'image'): string
    {
        $dimensions = @getimagesize($file->getRealPath());

        if (! $dimensions) {
            throw ValidationException::withMessages([
                $field => 'File slider tidak dapat dibaca sebagai gambar.',
            ]);
        }

        [$width, $height] = $dimensions;

        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT) {
            throw ValidationException::withMessages([
                $field => 'Gambar slider minimal 600×244 px (rasio 150:61).',
            ]);
        }

        if (abs(($width / $height) - self::RATIO) > 0.01) {
            throw ValidationException::withMessages([
                $field => 'Gambar slider wajib rasio 150:61 (contoh 1200×488 atau 1500×610).',
            ]);
        }

        $contents = @file_get_contents($file->getRealPath());
        $source = $contents !== false ? @imagecreatefromstring($contents) : false;

        if (! $source) {
            throw ValidationException::withMessages([
                $field => 'Format gambar tidak didukung. Gunakan JPG, PNG, atau WebP.',
            ]);
        }

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            self::WIDTH,
            self::HEIGHT,
            $width,
            $height
        );

        ob_start();

        if (function_exists('imagewebp')) {
            imagewebp($canvas, null, 84);
            $extension = 'webp';
        } else {
            imagejpeg($canvas, null, 86);
            $extension = 'jpg';
        }

        $binary = ob_get_clean() ?: '';

        imagedestroy($canvas);
        imagedestroy($source);

        if ($binary === '') {
            throw ValidationException::withMessages([
                $field => 'Gagal memproses gambar slider.',
            ]);
        }

        $path = trim($folder, '/').'/'.Str::uuid().'.'.$extension;
        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    public function delete(?string $path): void
    {
        if (! $path || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
