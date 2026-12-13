<?php

namespace Tests\Feature;

use App\Models\Flight;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Filter lama perjalanan tiket PP ("12D" = berangkat tgl 1, terbang pulang tgl 12). */
class FlightTripDaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makePp(string $depart, string $returnDepart): Flight
    {
        $base = Flight::where('trip_type', 'pp')->firstOrFail()->replicate(['trip_days']);
        $base->segments = [['flight_number' => 'JT 100', 'origin_code' => 'KNO', 'destination_code' => 'JED', 'depart_at' => "$depart 08:00", 'arrive_at' => "$depart 17:00"]];
        $base->return_segments = [['flight_number' => 'JT 101', 'origin_code' => 'JED', 'destination_code' => 'KNO', 'depart_at' => "$returnDepart 19:00", 'arrive_at' => date('Y-m-d', strtotime("$returnDepart +1 day")).' 11:00']];
        $base->save();

        return $base->fresh();
    }

    public function test_lama_perjalanan_dihitung_dari_tanggal_berangkat_sampai_terbang_pulang(): void
    {
        $f = $this->makePp(now()->addMonths(2)->format('Y-m-01'), now()->addMonths(2)->format('Y-m-12'));
        $this->assertSame(12, $f->trip_days);

        $oneway = Flight::where('trip_type', 'oneway')->first();
        $this->assertNull($oneway?->trip_days);
    }

    public function test_filter_hari_hanya_menampilkan_tiket_pp_dengan_durasi_itu(): void
    {
        $month = now()->addMonths(2);
        $f12 = $this->makePp($month->format('Y-m-01'), $month->format('Y-m-12'));
        $f15 = $this->makePp($month->format('Y-m-03'), $month->format('Y-m-17'));

        $this->get('/tiket-pesawat')->assertInertia(fn (Assert $p) => $p
            ->where('tripDays', fn ($d) => collect($d)->contains(12) && collect($d)->contains(15)));

        $this->get('/tiket-pesawat?hari=12')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('searched', true)
            ->where('results', fn ($r) => collect($r)->isNotEmpty()
                && collect($r)->every(fn ($x) => $x['trip_type'] === 'pp' && (int) $x['trip_days'] === 12)
                && collect($r)->pluck('id')->contains($f12->id)
                && ! collect($r)->pluck('id')->contains($f15->id)));
    }

    public function test_kota_asal_tujuan_bisa_diketik_bebas(): void
    {
        $month = now()->addMonths(2);
        $f = $this->makePp($month->format('Y-m-01'), $month->format('Y-m-12')); // KNO → JED

        foreach (['KNO', 'kno', 'Medan', 'med'] as $asal) {
            $this->get('/tiket-pesawat?asal='.urlencode($asal).'&tujuan=jeddah')->assertOk()->assertInertia(fn (Assert $p) => $p
                ->where('results', fn ($r) => collect($r)->pluck('id')->contains($f->id)));
        }
        // kota yang belum ada tiketnya → hasil kosong, bukan error
        $this->get('/tiket-pesawat?asal=Surabaya&tujuan=JED')->assertOk()->assertInertia(fn (Assert $p) => $p->where('results', []));

        // saran kota: semua bandara, yang ada tiketnya ditandai & tampil lebih dulu
        $this->get('/tiket-pesawat')->assertInertia(fn (Assert $p) => $p
            ->where('airports.0.available', true)
            ->where('airports', fn ($a) => collect($a)->contains(fn ($x) => $x['code'] === 'SUB' && $x['available'] === false)));
    }
}
