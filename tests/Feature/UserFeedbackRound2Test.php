<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Refund;
use App\Models\User;
use App\Support\AgentMessage;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Temuan uji coba 16/12/2026: tanggal Private di luar rentang, tanggal lampau, formulir refund,
 * provinsi + kabupaten/kota, verifikasi email baru, siaran agen hanya paket yang bisa dipesan,
 * menu Kirim Promo dihapus, dan peringatan antrean email tertahan.
 */
class UserFeedbackRound2Test extends TestCase
{
    use RefreshDatabase;

    private function package(string $category = 'grup', array $attr = []): Package
    {
        return Package::create($attr + [
            'name' => 'Paket '.$category, 'slug' => 'paket-'.Str::random(6), 'type' => 'reguler', 'category' => $category, 'duration_days' => 12,
            'price_quad' => 10000000, 'price_triple' => 0, 'price_double' => 0, 'min_deposit' => 3000000, 'is_active' => true,
        ]);
    }

    private function booking(User $u): Booking
    {
        $pkg = $this->package();
        $dep = $pkg->departures()->create(['departure_date' => today()->addDays(120), 'return_date' => today()->addDays(131), 'quota' => 10]);
        $this->actingAs($u)->post(route('checkout.package.store'), [
            'departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => [['full_name' => 'Siti Aminah', 'gender' => 'P', 'birth_date' => '1990-05-01']],
        ])->assertSessionHasNoErrors();
        $b = Booking::latest('id')->first();
        $b->forceFill(['paid_amount' => 5_000_000])->save();

        return $b;
    }

    public function test_tanggal_private_valid_langsung_terisi_dan_tanggal_lampau_diberi_pesan(): void
    {
        $pkg = $this->package('private');
        $u = User::factory()->create();
        $valid = today()->addDays(90)->toDateString();

        $this->actingAs($u)->get(route('checkout.package', ['package' => $pkg->slug, 'tanggal' => $valid, 'kamar' => 'quad', 'jamaah' => 2]))
            ->assertInertia(fn ($p) => $p->where('selectedDate', $valid)->where('selectedRoom', 'quad')->where('selectedPax', 2)->where('dateNotice', null));

        $this->actingAs($u)->get(route('checkout.package', ['package' => $pkg->slug, 'tanggal' => '2007-02-02', 'kamar' => 'quad', 'jamaah' => 2]))
            ->assertInertia(fn ($p) => $p->where('selectedDate', null)->where('dateNotice', fn ($m) => str_contains($m, 'tidak dapat dipesan')));
    }

    public function test_pengajuan_tiket_menolak_tanggal_lampau(): void
    {
        // alur tiket 18/12/2026: tanggal dipilih di form pengajuan, minimal 7 hari dari hari ini
        $this->get(route('flights.index'))->assertOk()->assertInertia(fn ($p) => $p->where('minDate', today()->addDays(7)->toDateString()));
    }

    public function test_refund_hanya_menampilkan_pesanan_yang_bisa_diajukan_dan_nominal_pembatalan_ditetapkan_sistem(): void
    {
        $u = User::factory()->create();
        $b = $this->booking($u);
        $form = ['order_type' => 'booking', 'order_code' => $b->code, 'type' => 'pembatalan', 'amount' => 1, // nominal diketik diabaikan
            'reason' => 'Ada keperluan keluarga yang mendesak sekali', 'bank_name' => 'BSI', 'account_number' => '1234567890', 'account_holder' => 'Siti'];

        $this->actingAs($u)->get(route('customer.refunds.index'))->assertInertia(fn ($p) => $p->has('eligible', 1)->where('eligible.0.paid', 5_000_000));

        $this->actingAs($u)->post(route('customer.refunds.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(5_000_000, Refund::first()->requested_amount);

        // sudah ada pengajuan yang ditinjau → pesanan hilang dari pilihan (bukan error merah)
        $this->actingAs($u)->get(route('customer.refunds.index'))->assertInertia(fn ($p) => $p->has('eligible', 0));
    }

    public function test_kabupaten_kota_harus_milik_provinsi_yang_dipilih(): void
    {
        $u = User::factory()->create();
        $base = ['name' => 'Jaya', 'phone' => '081234567890', 'nik' => '1271010101900001', 'birth_place' => 'Medan',
            'birth_date' => '1990-01-01', 'gender' => 'L', 'address' => 'Jl. A', 'email' => $u->email];

        $this->actingAs($u)->patch(route('profile.update'), $base + ['province' => 'Aceh', 'city' => 'Kota Medan'])->assertSessionHasErrors('city');
        $this->actingAs($u)->patch(route('profile.update'), $base + ['province' => 'Provinsi Fiktif', 'city' => 'Kota Medan'])->assertSessionHasErrors('province');
        $this->actingAs($u)->patch(route('profile.update'), $base + ['province' => 'Sumatera Utara', 'city' => 'Kota Medan'])->assertSessionHasNoErrors();
        $this->assertSame(['Sumatera Utara', 'Kota Medan'], [$u->fresh()->province, $u->fresh()->city]);
    }

    public function test_ganti_email_mengirim_tautan_verifikasi(): void
    {
        Notification::fake();
        $u = User::factory()->create();
        $this->actingAs($u)->patch(route('profile.update'), [
            'name' => 'Jaya', 'phone' => '081234567890', 'nik' => '1271010101900001', 'birth_place' => 'Medan', 'birth_date' => '1990-01-01',
            'gender' => 'L', 'address' => 'Jl. A', 'province' => 'Sumatera Utara', 'city' => 'Kota Medan', 'email' => 'baru.sekali@gmail.com',
        ])->assertSessionHasNoErrors();

        $this->assertNull($u->fresh()->email_verified_at);
        Notification::assertSentTo($u->fresh(), VerifyEmail::class);
    }

    public function test_siaran_agen_hanya_paket_yang_bisa_dipesan(): void
    {
        $tanpaJadwal = $this->package('grup', ['name' => 'Grup Tanpa Jadwal']);
        $berjadwal = $this->package('grup', ['name' => 'Grup Berjadwal']);
        $berjadwal->departures()->create(['departure_date' => today()->addDays(60), 'return_date' => today()->addDays(71), 'quota' => 10]);
        $this->package('private', ['name' => 'Private Aktif']);
        $this->package('private', ['name' => 'Private Nonaktif', 'is_active' => false]);

        $labels = AgentMessage::options()['paket']->pluck('label')->all();
        $this->assertEqualsCanonicalizing(['Grup Berjadwal', 'Private Aktif'], $labels);
        $this->assertNull(AgentMessage::build('paket', $tanpaJadwal->id));
    }

    public function test_menu_kirim_promo_dihapus_dan_antrean_tertahan_diperingatkan(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/promo')->assertNotFound();

        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp()]);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertInertia(fn ($p) => $p->where('stuckQueue.count', 1));
    }
}
