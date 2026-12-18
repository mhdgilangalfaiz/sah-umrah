<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Paket dari flyer Desember 2026: Umrah Awal Ramadhan, Umrah Akhir Ramadhan, Umrah Syawal 2027 (grup)
 * dan Umroh Private 12 Hari — Maysan Al Mashaer (private). Flyer dipakai sebagai gambar sampul.
 *
 * Aman dijalankan berulang: paket yang slug-nya sudah ada TIDAK ditimpa (agar perubahan admin tetap aman),
 * jadwal keberangkatan hanya ditambahkan bila tanggalnya belum ada.
 *
 *   php artisan db:seed --class=FlyerPackageSeeder
 */
class FlyerPackageSeeder extends Seeder
{
    private const DOCS = ['Paspor berlaku minimal 8 bulan', 'Pas foto 4x6 latar putih (80% wajah)', 'Fotokopi KTP & Kartu Keluarga', 'Buku nikah (suami-istri)', 'Akta lahir (anak)', 'Sertifikat vaksin meningitis'];

    private const RAMADHAN_FACILITIES = ['Tiket pesawat PP', 'Visa umrah', 'Hotel sesuai paket', 'Bus AC', 'Makan 3x sehari', 'Mutawwif', 'Manasik umrah', 'Perlengkapan umrah', 'City tour standar', 'Air zam-zam 5 liter'];

    private const RAMADHAN_DESCRIPTION = 'Rasakan kekhusyukan ibadah umrah di bulan suci Ramadhan bersama PT. Sumatera Andalan Haramain. Perjalanan dibimbing mutawwif berpengalaman, termasuk manasik, perlengkapan, dan city tour.';

    public function run(): void
    {
        foreach ($this->packages() as $d) {
            $departures = $d['departures'];
            $poster = $d['poster'];
            unset($d['departures'], $d['poster']);

            $package = Package::withTrashed()->where('slug', $d['slug'])->first();
            if (! $package) {
                $cover = 'packages/poster-'.$poster;
                Storage::disk('public')->put($cover, file_get_contents(__DIR__.'/assets/posters/'.$poster));
                $package = Package::create($d + [
                    'cover_image' => $cover, 'itinerary' => null, 'document_requirements' => self::DOCS,
                    'departure_city' => 'Medan (KNO)', 'type' => 'reguler', 'min_deposit' => 3000000,
                    'is_featured' => false, 'is_active' => true,
                ]);
            }

            foreach ($departures as $date) {
                $dep = Carbon::parse($date);
                $package->departures()->firstOrCreate(['departure_date' => $dep->toDateString()], [
                    'return_date' => $dep->copy()->addDays($package->duration_days - 1)->toDateString(), 'quota' => 45,
                ]);
            }
        }
    }

    private function packages(): array
    {
        return [
            [
                'poster' => 'umrah-awal-ramadhan.jpg', 'departures' => ['2027-02-07'],
                'name' => 'Umrah Awal Ramadhan', 'slug' => 'umrah-awal-ramadhan', 'category' => 'grup', 'duration_days' => 12,
                'summary' => 'Umrah di awal bulan suci Ramadhan, berangkat 07 Februari 2027. Hotel Hibbah Makkah & Astoneast Madinah.',
                'description' => self::RAMADHAN_DESCRIPTION,
                'airline' => null, 'includes_flight' => true,
                'hotel_makkah' => 'Hibbah Hotel', 'hotel_madinah' => 'Astoneast',
                'price_quad' => 35900000, 'price_triple' => 0, 'price_double' => 0,
                'facilities' => self::RAMADHAN_FACILITIES, 'excludes' => ['Pembuatan paspor', 'Vaksin meningitis'],
            ],
            [
                'poster' => 'umrah-akhir-ramadhan.jpg', 'departures' => ['2027-02-23'],
                'name' => 'Umrah Akhir Ramadhan', 'slug' => 'umrah-akhir-ramadhan', 'category' => 'grup', 'duration_days' => 16,
                'summary' => 'Umrah di 10 malam terakhir Ramadhan, berangkat 23 Februari 2027. 10 hari di Makkah (Mahater) & 6 hari di Madinah (Astoneast).',
                'description' => self::RAMADHAN_DESCRIPTION,
                'airline' => null, 'includes_flight' => true,
                'hotel_makkah' => 'Mahater Hotel', 'hotel_madinah' => 'Astoneast',
                'price_quad' => 45000000, 'price_triple' => 0, 'price_double' => 0,
                'facilities' => self::RAMADHAN_FACILITIES, 'excludes' => ['Pembuatan paspor', 'Vaksin meningitis'],
            ],
            [
                'poster' => 'umrah-syawal-2027.jpg', 'departures' => ['2027-03-16', '2027-03-17'],
                'name' => 'Umrah Syawal 2027', 'slug' => 'umrah-syawal-2027', 'category' => 'grup', 'duration_days' => 11,
                'summary' => 'Program 11 hari bersama Oman Air, tiket & hotel confirm, plus pengalaman istimewa di Oman dan Thaif. 2 pilihan keberangkatan: 16 Maret 2027 (landing Madinah) atau 17 Maret 2027 (landing Thaif).',
                'description' => "Perjalanan ibadah dengan persiapan matang, tiket & hotel confirm, serta pengalaman istimewa di Oman dan Thaif.\n\nTersedia 2 pilihan keberangkatan dengan rute berbeda:\n• 16 Maret 2027 — landing di Madinah (awal ibadah di Masjid Nabawi)\n• 17 Maret 2027 — landing di Thaif (langsung menuju Makkah)",
                'airline' => 'Oman Air', 'includes_flight' => true,
                'hotel_makkah' => null, 'hotel_madinah' => null,
                'price_quad' => 33500000, 'price_triple' => 35000000, 'price_double' => 37000000,
                'facilities' => ['Tiket pesawat Oman Air PP', 'Hotel confirm (Makkah & Madinah)', 'STPC menginap di Oman + city tour', 'City tour Thaif', 'Tour leader & pembimbing', 'Asuransi & handling Saudi'],
                'excludes' => null,
            ],
            [
                'poster' => 'umroh-private-12-hari-maysan.jpg', 'departures' => [],
                'name' => 'Umroh Private 12 Hari — Maysan Al Mashaer', 'slug' => 'umroh-private-12-hari-maysan-al-mashaer', 'category' => 'private', 'duration_days' => 12,
                'summary' => 'Paket umroh 12 hari, minimal 10 pax/group. Hotel Maysan Al Mashaer Makkah (3 malam) & Astoneast Madinah (7 malam). Harga berlaku periode 05 Jan – 08 Feb 2027.',
                'description' => "Paket umroh 12 hari untuk keluarga atau rombongan Anda sendiri, minimal 10 pax/group. Paket bisa dikustom sesuai kebutuhan.\n\n• Makkah: Maysan Al Mashaer (3 malam)\n• Madinah: Astoneast (7 malam)\n• Harga berlaku periode 05 Jan – 08 Feb 2027\n• Batas kurs Rp18.500/dolar",
                'airline' => null, 'includes_flight' => true,
                'hotel_makkah' => 'Maysan Al Mashaer', 'hotel_madinah' => 'Astoneast',
                'price_quad' => 39965000, 'price_triple' => 41965000, 'price_double' => 43965000,
                'facilities' => ['Tiket pesawat Lion Air / Batik Air', 'Hotel Makkah & Madinah', 'Visa umroh', 'Tour leader', 'Muthowif', 'Transportasi', 'City tour Makkah & Madinah', 'Umroh 3x', 'Airport handling KSA', 'Air zam-zam 5 liter/orang'],
                'excludes' => ['Pembuatan/perpanjangan paspor', 'Vaksin meningitis & polio', 'Perlengkapan (Rp1 juta)'],
            ],
        ];
    }
}
