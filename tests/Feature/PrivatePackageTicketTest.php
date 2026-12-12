<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Umrah Private: paket termasuk tiket vs tanpa tiket pesawat, dan tipe kamar yang tidak dijual (harga 0). */
class PrivatePackageTicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_seeder_membuat_paket_private_termasuk_dan_tanpa_tiket(): void
    {
        $private = Package::where('category', 'private')->get();
        $this->assertCount(4, $private);
        $this->assertSame(2, $private->where('includes_flight', true)->count());
        $lainnya = $private->firstWhere('includes_flight', false);
        $this->assertNull($lainnya->airline);
        $this->assertSame(0, $lainnya->price_triple);
        $this->assertFalse($lainnya->roomAvailable('triple'));
        $this->assertTrue($lainnya->roomAvailable('quad'));
    }

    public function test_daftar_umrah_private_bisa_disaring_termasuk_atau_tanpa_tiket(): void
    {
        $this->get('/paket-umrah?kategori=private')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('packages.data', 4)->where('ticketCounts.termasuk', 2)->where('ticketCounts.tanpa', 2));

        $this->get('/paket-umrah?kategori=private&tiket=tanpa')->assertInertia(fn (Assert $p) => $p
            ->has('packages.data', 2)->where('packages.data', fn ($d) => collect($d)->every(fn ($x) => $x['includes_flight'] === false)));

        $this->get('/paket-umrah?kategori=private&tiket=termasuk')->assertInertia(fn (Assert $p) => $p
            ->has('packages.data', 2)->where('packages.data', fn ($d) => collect($d)->every(fn ($x) => $x['includes_flight'] === true)));
    }

    public function test_tipe_kamar_berharga_nol_tidak_bisa_dipesan(): void
    {
        $pkg = Package::where('category', 'private')->where('includes_flight', false)->first();
        $dep = $pkg->departures()->create(['departure_date' => today()->addMonths(3), 'return_date' => today()->addMonths(3)->addDays(11), 'quota' => 0]);
        $user = User::where('email', 'jaya.demo@gmail.com')->first();

        // dari halaman detail: kamar yang tidak dijual tidak ikut terpilih di checkout
        $this->actingAs($user)->get(route('checkout.package', ['package' => $pkg->slug, 'departure' => $dep->id, 'kamar' => 'double']))
            ->assertInertia(fn (Assert $p) => $p->where('selectedRoom', null));

        try {
            app(BookingService::class)->create($user, $dep, 'double', [[]], 'lunas');
            $this->fail('Kamar berharga 0 seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('room_type', $e->errors());
        }
    }

    public function test_admin_menyimpan_paket_tanpa_tiket_tanpa_maskapai(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();
        $pkg = Package::where('category', 'private')->where('includes_flight', true)->first();
        $base = array_merge($pkg->only('name', 'category', 'type', 'duration_days', 'departure_city', 'hotel_makkah_star', 'hotel_madinah_star', 'price_quad', 'price_triple', 'price_double', 'min_deposit'), ['is_active' => true]);

        $this->actingAs($admin)->put("/admin/paket/{$pkg->id}", $base + ['airline' => 'Lion Air', 'includes_flight' => false])->assertSessionHasNoErrors();
        $pkg->refresh();
        $this->assertFalse($pkg->includes_flight);
        $this->assertNull($pkg->airline);

        // harga Quad wajib diisi (> 0)
        $this->actingAs($admin)->put("/admin/paket/{$pkg->id}", ['price_quad' => 0] + $base)->assertSessionHasErrors('price_quad');
    }

    private function orderPrivate(array $override = []): \Illuminate\Testing\TestResponse
    {
        $user = User::where('email', 'jaya.demo@gmail.com')->first();
        $pkg = Package::where('category', 'private')->where('includes_flight', true)->first();

        return $this->actingAs($user)->post(route('checkout.package.store'), array_merge([
            'package_id' => $pkg->id,
            'departure_date' => today()->addDays(90)->toDateString(),
            'room_type' => 'quad',
            'scheme' => 'cicilan',
            'agree' => true,
            'passengers' => [['full_name' => 'Siti Aminah', 'gender' => 'P', 'birth_date' => '1990-05-01']],
        ], $override));
    }

    public function test_jamaah_umrah_private_memilih_tanggal_keberangkatan_sendiri(): void
    {
        $pkg = Package::where('category', 'private')->where('includes_flight', true)->first();
        $date = today()->addDays(90);

        // halaman paket & checkout mengirim rentang tanggal yang boleh dipilih
        $this->get(route('packages.show', $pkg->slug))->assertInertia(fn (Assert $p) => $p->where('flexible', Package::flexibleDateRange()));

        $this->orderPrivate()->assertSessionHasNoErrors()->assertRedirect();

        $dep = $pkg->departures()->whereDate('departure_date', $date)->first();
        $this->assertNotNull($dep, 'jadwal untuk tanggal pilihan dibuat otomatis');
        $this->assertSame(0, (int) $dep->quota); // kuota fleksibel
        $this->assertSame($date->copy()->addDays($pkg->duration_days - 1)->toDateString(), $dep->return_date->toDateString());
        $this->assertSame(1, $dep->bookings()->count());

        // pemesan kedua di tanggal yang sama memakai jadwal yang sama
        $this->orderPrivate(['passengers' => [['full_name' => 'Ahmad', 'gender' => 'L', 'birth_date' => '1985-01-01']]])->assertSessionHasNoErrors();
        $this->assertSame(1, $pkg->departures()->whereDate('departure_date', $date)->count());
    }

    public function test_tanggal_terlalu_dekat_atau_paket_grup_ditolak(): void
    {
        // lebih cepat dari H-40 + jeda → ditolak
        $this->orderPrivate(['departure_date' => today()->addDays(20)->toDateString()])->assertSessionHasErrors('departure');
        // lebih dari batas maksimal
        $this->orderPrivate(['departure_date' => today()->addDays(400)->toDateString()])->assertSessionHasErrors('departure');

        // paket grup tetap wajib memilih jadwal yang dibuat admin
        $grup = Package::where('category', 'grup')->first();
        $this->orderPrivate(['package_id' => $grup->id])->assertSessionHasErrors('departure');
        $this->assertSame(0, $grup->departures()->whereDate('departure_date', today()->addDays(90))->count());
    }
}
