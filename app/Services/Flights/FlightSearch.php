<?php

namespace App\Services\Flights;

use App\Models\Flight;
use App\Support\Airports;
use Carbon\Carbon;

/**
 * Pencarian seat pesawat.
 * TIDAK memakai API maskapai: seat diperoleh dari mitra dan diperbarui manual oleh admin setiap hari.
 * Setiap pembelian di web langsung mengurangi seats_available (lihat CheckoutController::storeFlight).
 * Arsitektur tetap siap diganti provider lain dengan method yang sama bila suatu saat diperlukan.
 */
class FlightSearch
{
    private function base()
    {
        return Flight::where('is_active', true)->where('depart_at', '>', now()->addHours(6));
    }

    public function search(array $c)
    {
        return $this->base()
            ->when($c['asal'] ?? null, fn ($q, $v) => $this->wherePlace($q, 'origin', $v))
            ->when($c['tujuan'] ?? null, fn ($q, $v) => $this->wherePlace($q, 'destination', $v))
            ->when($c['tanggal'] ?? null, fn ($q, $v) => $q->whereDate('depart_at', '>=', $v)->whereDate('depart_at', '<=', Carbon::parse($v)->addDays(3)))
            ->when($c['kelas'] ?? null, fn ($q, $v) => $q->where('cabin_class', $v))
            ->when($c['jenis'] ?? null, fn ($q, $v) => $q->where('trip_type', $v))
            // "12D" dst. — otomatis hanya tiket PP
            ->when($c['hari'] ?? null, fn ($q, $v) => $q->where('trip_type', 'pp')->where('trip_days', (int) $v))
            ->when($c['transit'] ?? null, fn ($q, $v) => $v === 'langsung' ? $q->where('transit_count', 0) : $q->where('transit_count', '>', 0))
            ->orderBy('depart_at')->orderBy('price')
            ->limit(60)->get();
    }

    /**
     * Kota asal/tujuan boleh diketik bebas: kode bandara ("SUB") atau nama kota ("surabaya", "sura").
     * Dicocokkan ke kode bandara dari daftar Airports dan ke nama kota pada data tiket.
     */
    private function wherePlace($q, string $side, string $value)
    {
        $value = trim($value);
        $codes = collect(Airports::LIST)
            ->filter(fn ($v, $code) => strcasecmp($code, $value) === 0 || mb_stripos($v[0], $value) !== false)
            ->keys()->all();

        return $q->where(fn ($w) => $w->whereIn("{$side}_code", $codes ?: ['-'])
            ->orWhere("{$side}_code", strtoupper($value))
            ->orWhere("{$side}_city", 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $value).'%'));
    }

    public function upcoming()
    {
        return $this->base()->orderBy('depart_at')->limit(20)->get();
    }

    /** Pilihan lama perjalanan PP yang benar-benar tersedia saat ini, mis. [12, 13, 15]. */
    public function tripDayOptions(): array
    {
        return $this->base()->where('trip_type', 'pp')->whereNotNull('trip_days')
            ->distinct()->orderBy('trip_days')->pluck('trip_days')->map(fn ($d) => (int) $d)->all();
    }

    /**
     * Saran kota untuk kolom Dari/Ke: semua bandara di daftar Airports, ditandai `available` bila ada tiket aktif.
     * Kota dengan tiket tersedia ditampilkan lebih dulu.
     */
    public function airports(): array
    {
        $withTickets = collect($this->activeAirports());
        $active = $withTickets->pluck('code')->flip();

        return collect(Airports::LIST)
            ->map(fn ($v, $code) => ['code' => $code, 'city' => $v[0], 'available' => $active->has($code)])
            ->merge($withTickets->reject(fn ($a) => isset(Airports::LIST[$a->code]))
                ->map(fn ($a) => ['code' => $a->code, 'city' => $a->city, 'available' => true]))
            ->sortBy([['available', 'desc'], ['city', 'asc']])
            ->values()->all();
    }

    /** Bandara yang punya tiket aktif saat ini. */
    private function activeAirports(): array
    {
        $o = Flight::where('is_active', true)->select('origin_code as code', 'origin_city as city')->distinct()->get();
        $d = Flight::where('is_active', true)->select('destination_code as code', 'destination_city as city')->distinct()->get();

        return $o->concat($d)->unique('code')->sortBy('city')->values()->all();
    }
}
