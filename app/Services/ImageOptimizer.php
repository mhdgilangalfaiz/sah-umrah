<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Kompres foto unggahan sebelum disimpan:
 *  - sisi terpanjang diperkecil ke maks $maxSide piksel (foto HP 4000px → 1920px),
 *  - JPEG/WebP disimpan ulang dengan kualitas 82, PNG dengan kompresi maksimal (transparansi tetap),
 *  - foto PNG besar tanpa bagian transparan diubah ke JPEG → mengembalikan file BARU (.jpg),
 *    jadi pemanggil wajib memakai nilai kembalian & menentukan nama/ekstensi SETELAH optimize(),
 *  - bila hasilnya tidak lebih kecil, file asli dipakai.
 * GIF/SVG dan file yang gagal dibaca dibiarkan apa adanya.
 */
class ImageOptimizer
{
    public const MAX_SIDE = 1920;

    private const QUALITY = 82;

    public static function optimize(UploadedFile $file, int $maxSide = self::MAX_SIDE): UploadedFile
    {
        $path = $file->getRealPath();
        $mime = $file->getMimeType();
        if (! $path || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! function_exists('imagecreatefromstring')) {
            return $file;
        }

        // Foto HP 12MP butuh ±50 MB RAM saat diolah → naikkan batas memori sementara secukupnya (maks 1 GB)
        $info = @getimagesize($path);
        if (! $info) {
            return $file;
        }
        $need = (int) ($info[0] * $info[1] * 5 * 1.8) + 64 * 1024 * 1024;
        if ($need > 1024 ** 3) {
            return $file; // terlalu besar untuk diolah aman → simpan apa adanya
        }
        self::ensureMemory(memory_get_usage() + $need);

        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (! $src) {
            return $file;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxSide / max($w, $h));
        $img = $src;
        if ($scale < 1) {
            $nw = (int) round($w * $scale);
            $nh = (int) round($h * $scale);
            $img = imagecreatetruecolor($nw, $nh);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagecopyresampled($img, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src); // lepas memori gambar asli
        } elseif ($mime !== 'image/jpeg') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }

        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($img, null, self::QUALITY),
            'image/png' => imagepng($img, null, 9),
            'image/webp' => imagewebp($img, null, self::QUALITY),
        };
        $out = (string) ob_get_clean();

        // Foto berformat PNG (tanpa bagian transparan) yang masih besar → simpan sebagai JPEG.
        // PNG cocok untuk logo, tapi foto 1600px bisa 800 KB; sebagai JPEG ±150 KB. Logo transparan tetap PNG.
        if ($mime === 'image/png' && strlen($out) > self::PNG_PHOTO_BYTES && ! self::hasTransparency($img)) {
            $jpeg = self::encodeJpeg($img);
            if ($jpeg !== '' && strlen($jpeg) < strlen($out)) {
                imagedestroy($img);

                return self::asJpeg($file, $jpeg);
            }
        }

        // diperkecil → selalu pakai hasil; ukuran sama → pakai bila lebih hemat
        if ($out !== '' && ($scale < 1 || strlen($out) < filesize($path))) {
            file_put_contents($path, $out);
            clearstatcache(true, $path);
        }

        imagedestroy($img);

        return $file;
    }

    /** PNG di atas ukuran ini (setelah dikompres) dianggap foto dan diubah ke JPEG bila tidak transparan. */
    private const PNG_PHOTO_BYTES = 250 * 1024;

    /** Cek sampel piksel (±40 ribu titik) apakah ada bagian transparan. */
    private static function hasTransparency(\GdImage $img): bool
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $step = max(1, (int) floor(sqrt(($w * $h) / 40000)));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function encodeJpeg(\GdImage $img): string
    {
        ob_start();
        imagejpeg($img, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** File unggahan baru berformat JPEG (nama asli diganti ekstensi .jpg) — pemanggil memberi nama setelah optimize(). */
    private static function asJpeg(UploadedFile $file, string $bytes): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        file_put_contents($tmp, $bytes);
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.jpg';

        return new UploadedFile($tmp, $name, 'image/jpeg', null, true);
    }

    private static function ensureMemory(int $bytes): void
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $n = (int) $limit;
        $current = match (strtolower(substr($limit, -1))) { 'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n };
        if ($bytes > $current) {
            @ini_set('memory_limit', (string) min($bytes, 1024 ** 3));
        }
    }
}
