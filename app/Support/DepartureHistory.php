<?php

namespace App\Support;

use App\Models\PackageDeparture;
use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * Pembersihan histori Monitor Keberangkatan ("Sudah lewat").
 * Pengaturan admin: tidak dihapus (bawaan) | 7 | 14 hari setelah tanggal berangkat.
 */
class DepartureHistory
{
    public const KEY = 'departure_history_retention_days';

    public const OPTIONS = [0 => 'Tidak dihapus otomatis', 7 => '1 minggu setelah berangkat', 14 => '2 minggu setelah berangkat'];

    public static function retentionDays(): int
    {
        $d = (int) Setting::get(self::KEY, 0);

        return array_key_exists($d, self::OPTIONS) ? $d : 0;
    }

    /** Waktu histori jadwal ini dibersihkan otomatis (null = tidak otomatis) */
    public static function purgeAt(PackageDeparture $d): ?CarbonInterface
    {
        $days = self::retentionDays();

        return $days ? $d->departure_date->copy()->startOfDay()->addDays($days) : null;
    }

    /**
     * Bersihkan satu jadwal dari histori: tanpa pesanan → dihapus permanen; ada pesanan → disembunyikan saja
     * (data pesanan, pembayaran & invoice jamaah tetap aman). Mengembalikan 'dihapus' | 'disembunyikan'.
     */
    public static function forget(PackageDeparture $d): string
    {
        if (! $d->bookings()->exists()) {
            $d->delete();

            return 'dihapus';
        }
        $d->forceFill(['history_hidden_at' => now()])->save();

        return 'disembunyikan';
    }
}
