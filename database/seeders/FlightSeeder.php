<?php

namespace Database\Seeders;

use App\Models\Airline;
use App\Models\FlightRoute;
use Illuminate\Database\Seeder;

/**
 * CONTOH rute tiket + harga perkiraan per penumpang (data demo). Di produksi admin mengisi sendiri
 * lewat menu Maskapai dan Rute & Harga Tiket. Tidak ada stok seat: harga final ditetapkan admin per pengajuan.
 * Aman dijalankan berulang (tidak membuat data ganda).
 */
class FlightSeeder extends Seeder
{
    public function run(): void
    {
        // [maskapai, negara asal, tujuan, harga sekali jalan, harga PP|null, keterangan]
        $routes = [
            ['Batik Air Malaysia', 'Indonesia', 'KUL', 800000, 1500000, 'Penerbangan langsung, bagasi 20 kg'],
            ['Batik Air Malaysia', 'Malaysia', 'KNO', 750000, 1450000, null],
            ['Batik Air Malaysia', 'Indonesia', 'JED', 8650000, 14750000, 'Transit Kuala Lumpur, bagasi 30 kg'],
            ['AirAsia', 'Indonesia', 'BKK', 1200000, 2200000, 'Bagasi dibeli terpisah'],
            ['AirAsia', 'Thailand', 'CGK', 1150000, null, null],
            ['Garuda Indonesia', 'Indonesia', 'MED', 9900000, 17900000, 'Penerbangan langsung, bagasi 46 kg'],
            ['Saudia', 'Indonesia', 'JED', 9250000, 16500000, 'Bagasi 46 kg'],
        ];

        foreach ($routes as [$name, $country, $dest, $oneway, $pp, $note]) {
            $airline = Airline::firstOrCreate(['name' => $name]);
            FlightRoute::firstOrCreate(
                ['airline_id' => $airline->id, 'origin_country' => $country, 'destination_code' => $dest],
                ['price_oneway' => $oneway, 'price_pp' => $pp, 'note' => $note, 'is_active' => true],
            );
        }
    }
}
