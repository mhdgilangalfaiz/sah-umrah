<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Paket Umrah Private / Family sesuai brosur (periode terbang September – 01 November 2026).
 * Dua jenis harga:
 *  - Termasuk tiket: tiket Lion Air PP, terbang langsung Medan (KNO) – Jeddah (JED).
 *  - Tanpa tiket (land arrangement): hotel + transportasi saja, jamaah bebas memilih kota keberangkatan & maskapai.
 * Brosur hanya mencantumkan harga Quad → Triple/Double = 0 (tidak dijual online, hubungi admin).
 * Jadwal keberangkatan diatur admin (periode brosur sudah lewat). Aman dijalankan berulang (dicocokkan lewat slug).
 */
class PrivatePackageSeeder extends Seeder
{
    private const DOCS = ['Paspor berlaku minimal 8 bulan', 'Pas foto 4x6 latar putih (80% wajah)', 'Fotokopi KTP & Kartu Keluarga', 'Buku nikah (suami-istri)', 'Akta lahir (anak)', 'Sertifikat vaksin meningitis'];

    public function run(): void
    {
        $packages = [
            ['private-12-hari-tiket.jpg', 12, true, 29623200],
            ['private-13-hari-tiket.jpg', 13, true, 30173200],
            ['private-12-hari-la.jpg', 12, false, 14123200],
            ['private-13-hari-la.jpg', 13, false, 14673200],
        ];

        foreach ($packages as [$poster, $days, $withFlight, $price]) {
            $name = "Umrah Private Family {$days} Hari — ".($withFlight ? 'Termasuk Tiket' : 'Tanpa Tiket');
            $cover = 'packages/poster-'.$poster;
            Storage::disk('public')->put($cover, file_get_contents(__DIR__.'/assets/posters/'.$poster));

            $summary = $withFlight
                ? "Umrah privat {$days} hari khusus keluarga / tim Anda, sudah termasuk tiket Lion Air PP terbang langsung Medan (KNO) – Jeddah (JED)."
                : "Umrah privat {$days} hari khusus keluarga / tim Anda, belum termasuk tiket pesawat — bebas pilih kota keberangkatan & maskapai.";

            $notes = [
                'Harga Quad (1 kamar ber-4) per orang.',
                'Berlaku periode terbang September – 01 November 2026.',
                'Batas nilai tukar dolar IDR 18.000/USD — harga dapat menyesuaikan bila kurs melebihi batas.',
                'Harga kamar Triple / Double: hubungi admin.',
                $withFlight ? null : 'Tiket pesawat PP diurus sendiri atau dipesan terpisah lewat menu Tiket Pesawat.',
            ];

            Package::withTrashed()->updateOrCreate(['slug' => str($name)->slug()->toString()], [
                'name' => $name, 'category' => 'private', 'type' => 'reguler', 'duration_days' => $days,
                'airline' => $withFlight ? 'Lion Air' : null, 'includes_flight' => $withFlight,
                'departure_city' => $withFlight ? 'Medan (KNO)' : 'Bebas pilih kota',
                'hotel_makkah' => 'Hibba Mohagereen', 'hotel_makkah_star' => 3, 'hotel_makkah_distance' => null,
                'hotel_madinah' => 'Astoneast', 'hotel_madinah_star' => 3, 'hotel_madinah_distance' => null,
                'price_quad' => $price, 'price_triple' => 0, 'price_double' => 0, 'min_deposit' => 3000000,
                'cover_image' => $cover,
                'summary' => $summary,
                'description' => $summary."\n\n".collect($notes)->filter()->map(fn ($n) => "• {$n}")->join("\n"),
                'facilities' => array_values(array_filter([
                    $withFlight ? 'Tiket pesawat Lion Air PP, terbang langsung Medan (KNO) – Jeddah (JED)' : 'Bebas pilih kota keberangkatan & maskapai',
                    'Hotel Makkah Hibba Mohagereen (5 malam)',
                    'Hotel Madinah Astoneast (5 malam)',
                    'Transportasi privat Toyota Hi-Ace (kapasitas 6 orang)',
                    'Berangkat hanya bersama keluarga / tim Anda',
                ])),
                'excludes' => $withFlight ? [] : ['Tiket pesawat PP (dapat dipesan terpisah lewat menu Tiket Pesawat)'],
                'itinerary' => [],
                'document_requirements' => self::DOCS,
                'is_featured' => false, 'is_active' => true, 'deleted_at' => null,
            ]);
        }
    }
}
