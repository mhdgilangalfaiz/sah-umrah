<?php

namespace App\Support;

/**
 * Daftar 38 provinsi & 514 kabupaten/kota Indonesia (kode Kemendagri, sumber wilayah.id).
 * Satu berkas dipakai bersama: dropdown di React (resources/js/data/wilayah.json) dan validasi di server.
 */
class Wilayah
{
    private static ?array $data = null;

    /** ['Aceh' => ['Kabupaten Aceh Selatan', …], …] */
    public static function all(): array
    {
        return self::$data ??= json_decode(file_get_contents(resource_path('js/data/wilayah.json')), true);
    }

    public static function provinces(): array
    {
        return array_keys(self::all());
    }

    public static function regencies(?string $province): array
    {
        return self::all()[$province] ?? [];
    }
}
