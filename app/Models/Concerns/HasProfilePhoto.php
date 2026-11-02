<?php

namespace App\Models\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Foto profil user disimpan di disk privat dan hanya dapat diakses melalui
 * route terautentikasi (users.photo), sehingga foto pegawai tidak terbuka publik.
 */
trait HasProfilePhoto
{
    /** Ukuran sisi (px) foto profil setelah di-crop persegi. */
    protected static int $profilePhotoSize = 320;

    public static function profilePhotoDisk(): string
    {
        return 'local';
    }

    /**
     * Simpan foto baru (crop persegi, resize, re-encode tanpa metadata EXIF)
     * lalu hapus foto lama.
     */
    public function updateProfilePhoto(UploadedFile $photo): void
    {
        [$binary, $extension] = $this->normalizeProfilePhoto($photo);

        $path = 'profile-photos/'.$this->getKey().'-'.Str::random(24).'.'.$extension;
        Storage::disk(static::profilePhotoDisk())->put($path, $binary);

        $previous = $this->profile_photo_path;

        $this->forceFill(['profile_photo_path' => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk(static::profilePhotoDisk())->delete($previous);
        }
    }

    public function deleteProfilePhoto(): void
    {
        if (! $this->profile_photo_path) {
            return;
        }

        Storage::disk(static::profilePhotoDisk())->delete($this->profile_photo_path);

        $this->forceFill(['profile_photo_path' => null])->save();
    }

    /**
     * URL foto profil (null jika belum ada). Parameter v berubah setiap
     * foto diganti sehingga cache browser otomatis diperbarui.
     */
    public function getProfilePhotoUrlAttribute(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        return route('users.photo', [
            'user' => $this->getKey(),
            'v' => substr(md5($this->profile_photo_path), 0, 10),
        ]);
    }

    public function getInitialsAttribute(): string
    {
        $first = trim((string) $this->first_name);
        $last = trim((string) $this->last_name);

        $initials = $last !== ''
            ? Str::substr($first, 0, 1).Str::substr($last, 0, 1)
            : Str::substr($first, 0, 2);

        if ($initials === '') {
            $initials = Str::substr((string) $this->email, 0, 1);
        }

        return Str::upper($initials !== '' ? $initials : '?');
    }

    /**
     * @return array{0: string, 1: string} [binary gambar, ekstensi file]
     */
    protected function normalizeProfilePhoto(UploadedFile $photo): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($photo->getRealPath()));

        if ($source === false) {
            throw ValidationException::withMessages([
                'photo' => 'File gambar tidak dapat diproses. Gunakan foto JPG, PNG, atau WEBP lain.',
            ]);
        }

        $source = $this->applyExifOrientation($source, $photo);

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $size = min(static::$profilePhotoSize, $side);

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        // Center-crop ke bentuk persegi kemudian resize
        imagecopyresampled(
            $canvas, $source,
            0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $size, $size,
            $side, $side
        );

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($canvas, null, 85);
            $extension = 'webp';
        } else {
            imagepng($canvas, null, 6);
            $extension = 'png';
        }
        $binary = (string) ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($source);

        return [$binary, $extension];
    }

    /**
     * Foto dari kamera HP sering tersimpan miring dengan tag EXIF Orientation.
     */
    protected function applyExifOrientation(\GdImage $image, UploadedFile $photo): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($photo->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($photo->getRealPath())['Orientation'] ?? 1);

        $angle = match ($orientation) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }
}
