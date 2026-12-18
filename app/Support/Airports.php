<?php

namespace App\Support;

/**
 * Daftar bandara + selisih zona waktu (jam dari UTC) + negara.
 * Jam berangkat/tiba di jadwal selalu jam LOKAL bandara, jadi selisih zona waktu
 * dipakai untuk menghitung durasi perjalanan yang benar (mis. KNO UTC+7 → JED UTC+3).
 * Negara dipakai rute tiket: admin memilih negara asal, pelanggan bebas memilih bandara di negara itu.
 * Tambahkan bandara baru di sini bila diperlukan.
 */
class Airports
{
    public const LIST = [
        // Indonesia
        'KNO' => ['Medan', 7, 'Indonesia'], 'CGK' => ['Jakarta', 7, 'Indonesia'], 'SUB' => ['Surabaya', 7, 'Indonesia'], 'BTH' => ['Batam', 7, 'Indonesia'],
        'PDG' => ['Padang', 7, 'Indonesia'], 'PKU' => ['Pekanbaru', 7, 'Indonesia'], 'BTJ' => ['Banda Aceh', 7, 'Indonesia'], 'PLM' => ['Palembang', 7, 'Indonesia'],
        'SOC' => ['Solo', 7, 'Indonesia'], 'JOG' => ['Yogyakarta', 7, 'Indonesia'], 'YIA' => ['Yogyakarta', 7, 'Indonesia'], 'KJT' => ['Majalengka', 7, 'Indonesia'],
        'SRG' => ['Semarang', 7, 'Indonesia'], 'BDO' => ['Bandung', 7, 'Indonesia'], 'MLG' => ['Malang', 7, 'Indonesia'], 'TKG' => ['Bandar Lampung', 7, 'Indonesia'],
        'DJB' => ['Jambi', 7, 'Indonesia'], 'BKS' => ['Bengkulu', 7, 'Indonesia'], 'PGK' => ['Pangkal Pinang', 7, 'Indonesia'], 'TNJ' => ['Tanjung Pinang', 7, 'Indonesia'],
        'PNK' => ['Pontianak', 7, 'Indonesia'], 'PKY' => ['Palangka Raya', 7, 'Indonesia'],
        'UPG' => ['Makassar', 8, 'Indonesia'], 'BPN' => ['Balikpapan', 8, 'Indonesia'], 'BDJ' => ['Banjarmasin', 8, 'Indonesia'], 'DPS' => ['Denpasar', 8, 'Indonesia'],
        'LOP' => ['Lombok', 8, 'Indonesia'], 'MDC' => ['Manado', 8, 'Indonesia'], 'KDI' => ['Kendari', 8, 'Indonesia'], 'PLW' => ['Palu', 8, 'Indonesia'],
        'GTO' => ['Gorontalo', 8, 'Indonesia'], 'KOE' => ['Kupang', 8, 'Indonesia'], 'BMU' => ['Bima', 8, 'Indonesia'], 'TRK' => ['Tarakan', 8, 'Indonesia'],
        'AMQ' => ['Ambon', 9, 'Indonesia'], 'TTE' => ['Ternate', 9, 'Indonesia'], 'SOQ' => ['Sorong', 9, 'Indonesia'], 'DJJ' => ['Jayapura', 9, 'Indonesia'],
        // Asia Tenggara & transit
        'KUL' => ['Kuala Lumpur', 8, 'Malaysia'], 'PEN' => ['Penang', 8, 'Malaysia'], 'JHB' => ['Johor Bahru', 8, 'Malaysia'], 'BKI' => ['Kota Kinabalu', 8, 'Malaysia'],
        'SIN' => ['Singapura', 8, 'Singapura'],
        'BKK' => ['Bangkok', 7, 'Thailand'], 'DMK' => ['Bangkok Don Mueang', 7, 'Thailand'], 'HKT' => ['Phuket', 7, 'Thailand'],
        'DXB' => ['Dubai', 4, 'Uni Emirat Arab'], 'AUH' => ['Abu Dhabi', 4, 'Uni Emirat Arab'], 'DOH' => ['Doha', 3, 'Qatar'], 'MCT' => ['Muscat', 4, 'Oman'],
        'IST' => ['Istanbul', 3, 'Turki'], 'CAI' => ['Kairo', 2, 'Mesir'], 'BAH' => ['Bahrain', 3, 'Bahrain'], 'KWI' => ['Kuwait', 3, 'Kuwait'], 'CMB' => ['Kolombo', 5.5, 'Sri Lanka'],
        // Arab Saudi
        'JED' => ['Jeddah', 3, 'Arab Saudi'], 'MED' => ['Madinah', 3, 'Arab Saudi'], 'RUH' => ['Riyadh', 3, 'Arab Saudi'], 'TIF' => ['Taif', 3, 'Arab Saudi'],
    ];

    public static function city(?string $code): string
    {
        $code = strtoupper((string) $code);

        return self::LIST[$code][0] ?? $code;
    }

    public static function offset(?string $code): ?float
    {
        return self::LIST[strtoupper((string) $code)][1] ?? null;
    }

    public static function country(?string $code): ?string
    {
        return self::LIST[strtoupper((string) $code)][2] ?? null;
    }

    /** Daftar negara (urutan sesuai daftar bandara, Indonesia pertama) */
    public static function countries(): array
    {
        return array_values(array_unique(array_column(self::LIST, 2)));
    }

    /** Kode bandara di satu negara */
    public static function codesIn(string $country): array
    {
        return array_keys(array_filter(self::LIST, fn ($v) => $v[2] === $country));
    }

    /** "Kuala Lumpur (KUL)" */
    public static function label(?string $code): string
    {
        return self::city($code).' ('.strtoupper((string) $code).')';
    }

    /** Untuk pilihan di form: [['code' => 'KNO', 'city' => 'Medan', 'country' => 'Indonesia'], ...] */
    public static function options(): array
    {
        return collect(self::LIST)->map(fn ($v, $k) => ['code' => $k, 'city' => $v[0], 'country' => $v[2]])->values()->all();
    }
}
