<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\PackageDeparture;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Audit backend 16/12/2026: paket nonaktif tidak bisa dipesan lewat departure_id, jadwal Private tidak kembar,
 * tanggal Private yang ditutup admin memberi pesan jelas, dan kunci idempotensi pembayaran dibatasi per pengguna.
 */
class BackendHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function package(string $category = 'grup', bool $active = true): Package
    {
        return Package::create([
            'name' => 'Paket '.$category, 'slug' => 'paket-'.Str::random(6), 'type' => 'reguler', 'category' => $category, 'duration_days' => 12,
            'price_quad' => 10000000, 'price_triple' => 11000000, 'price_double' => 12000000, 'min_deposit' => 3000000, 'is_active' => $active,
        ]);
    }

    private function order(User $u, array $data)
    {
        return $this->actingAs($u)->post(route('checkout.package.store'), $data + [
            'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => [['full_name' => 'Siti Aminah', 'gender' => 'P', 'birth_date' => '1990-05-01']],
        ]);
    }

    public function test_paket_nonaktif_atau_terhapus_tidak_bisa_dipesan_lewat_departure_id(): void
    {
        $u = User::factory()->create();
        foreach (['nonaktif', 'terhapus'] as $case) {
            $pkg = $this->package();
            $dep = $pkg->departures()->create(['departure_date' => today()->addDays(120), 'return_date' => today()->addDays(131), 'quota' => 10]);
            $case === 'nonaktif' ? $pkg->update(['is_active' => false]) : $pkg->delete();

            $this->order($u, ['departure_id' => $dep->id])->assertSessionHasErrors('departure');
            $this->assertSame(0, Booking::where('package_departure_id', $dep->id)->count(), $case);
        }
    }

    public function test_jadwal_private_satu_per_tanggal(): void
    {
        $pkg = $this->package('private');
        $date = today()->addDays(90)->toDateString();
        $a = $pkg->departureForDate($date);
        $b = $pkg->departureForDate($date);
        $this->assertSame($a->id, $b->id);

        // indeks unik menolak jadwal kembar meski dibuat langsung (mis. dua pemesanan di detik yang sama)
        $this->expectException(UniqueConstraintViolationException::class);
        PackageDeparture::create(['package_id' => $pkg->id, 'departure_date' => $date, 'return_date' => today()->addDays(101)->toDateString(), 'quota' => 0]);
    }

    public function test_tanggal_private_yang_ditutup_admin_memberi_pesan_jelas(): void
    {
        $pkg = $this->package('private');
        $date = today()->addDays(90)->toDateString();
        $pkg->departureForDate($date)->update(['status' => 'closed']);

        $this->order(User::factory()->create(), ['package_id' => $pkg->id, 'departure_date' => $date])
            ->assertSessionHasErrors(['departure' => 'Tanggal '.today()->addDays(90)->translatedFormat('d F Y').' tidak tersedia untuk paket ini. Silakan pilih tanggal keberangkatan lain.']);
    }

    public function test_kunci_idempotensi_tidak_mengembalikan_pembayaran_pengguna_lain(): void
    {
        $pkg = $this->package();
        $dep = $pkg->departures()->create(['departure_date' => today()->addDays(120), 'return_date' => today()->addDays(131), 'quota' => 10]);
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $this->order($a, ['departure_id' => $dep->id])->assertSessionHasNoErrors();
        $this->order($b, ['departure_id' => $dep->id])->assertSessionHasNoErrors();
        [$ba, $bb] = Booking::orderBy('id')->get()->all();

        $key = (string) Str::uuid();
        $svc = app(PaymentService::class);
        $pa = $svc->create($ba, $a, 'va_bsi', null, $key);
        $pb = $svc->create($bb, $b, 'va_bsi', null, $key);

        $this->assertNotSame($pa->id, $pb->id, 'kunci yang sama dari pengguna lain membuat transaksi sendiri');
        $this->assertSame($b->id, $pb->user_id);
        $this->assertSame($pa->id, $svc->create($ba, $a, 'va_bsi', null, $key)->id, 'klik ganda pengguna yang sama tetap idempoten');
        $this->assertSame(2, Payment::count());
    }
}
