<?php

namespace Tests\Feature;

use App\Models\Airline;
use App\Models\Booking;
use App\Models\FlightRoute;
use App\Models\Package;
use App\Models\PackageDeparture;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\DepartureHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TicketOrders;
use Tests\TestCase;

/**
 * Masukan 18/12/2026 (ronde 3): pengingat H-1 penerbangan/umrah, paket berjadwal tampil lebih dulu,
 * bukti transfer saat menyetujui refund, hapus otomatis histori keberangkatan, input nominal Rupiah, maskapai langsung tampil.
 */
class UserFeedbackRound3Test extends TestCase
{
    use RefreshDatabase, TicketOrders;

    private function package(string $name, int $price): Package
    {
        return Package::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => $price, 'price_triple' => $price, 'price_double' => $price, 'min_deposit' => 3000000, 'airline' => 'Saudia']);
    }

    public function test_pengingat_h1_penerbangan_berangkat_dan_pulang_lewat_email(): void
    {
        Notification::fake();
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $order = $this->requestTicket($u, ['pax_count' => 2, 'depart_date' => now()->addDays(10)->toDateString(), 'round_trip' => true, 'return_date' => now()->addDays(20)->toDateString()],
            $this->ticketRoute(1000000, 1800000, 'KUL'));
        $order = $this->priceTicket($order, 2000000, ['ticket_info' => "OD361 28DEC KNOKUL 0810 1025\nOD360 07JAN KULKNO 1130 1145", 'return_date' => now()->addDays(20)->toDateString()]);
        $order->applyPayment(new Payment(['amount' => $order->total_amount]));

        $this->travel(9)->days();
        $this->artisan('reminders:departures')->assertSuccessful();
        $this->artisan('reminders:departures')->assertSuccessful(); // cron ganda tidak mengirim dua kali
        $this->assertCount(1, Notification::sent($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Besok Penerbangan Anda')));
        Notification::assertSentTo($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Besok Penerbangan Anda') && $n->mail
            && str_contains($n->message, 'OD361 28DEC KNOKUL') && str_contains($n->message, 'Medan (KNO) → Kuala Lumpur (KUL)') && str_contains($n->message, '2 orang'));

        $this->travel(10)->days();
        $this->artisan('reminders:departures')->assertSuccessful();
        Notification::assertSentTo($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Besok Penerbangan Pulang') && str_contains($n->message, 'Kuala Lumpur (KUL) → Medan (KNO)'));
    }

    public function test_pengingat_h1_umrah_berisi_detail_paket(): void
    {
        Notification::fake();
        $u = User::factory()->create();
        $dep = $this->package('Umrah Barokah', 30000000)->departures()->create(['departure_date' => now()->addDays(40), 'return_date' => now()->addDays(48), 'quota' => 10]);
        $this->actingAs($u)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => [['full_name' => 'Jaya', 'gender' => 'L', 'birth_date' => '1990-01-01']]])->assertSessionHasNoErrors();
        $b = Booking::sole();
        $b->applyPayment(new Payment(['amount' => $b->total_amount]));
        $b->refresh()->update(['departure_info' => ['meeting_at' => now()->addDays(40)->setTime(5, 0)->toDateTimeString(), 'meeting_point' => 'Bandara Kualanamu Gate 3', 'flight_info' => 'SV 817 07.00']]);

        $this->travel(39)->days();
        $this->artisan('reminders:departures')->assertSuccessful();
        Notification::assertSentTo($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Besok Berangkat Umrah') && $n->mail
            && str_contains($n->message, 'SV 817') && str_contains($n->message, 'Bandara Kualanamu Gate 3') && str_contains($n->message, $b->code));
    }

    public function test_paket_yang_punya_jadwal_tampil_lebih_dulu(): void
    {
        $this->package('Tanpa Jadwal Murah', 20000000);
        $this->package('Ada Jadwal Mahal', 40000000)->departures()->create(['departure_date' => now()->addDays(60), 'return_date' => now()->addDays(68), 'quota' => 10]);

        $this->get(route('packages.index', ['kategori' => 'grup']))->assertInertia(fn (Assert $p) => $p
            ->where('packages.data.0.name', 'Ada Jadwal Mahal')->where('packages.data.1.name', 'Tanpa Jadwal Murah'));
    }

    public function test_admin_bisa_melampirkan_bukti_transfer_saat_menyetujui_refund(): void
    {
        Storage::fake('local');
        config(['filesystems.private_disk' => 'local']);
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $order = $this->ticketOrder($u, 2, 1000000, 90);
        $order->applyPayment(new Payment(['amount' => 2000000]));
        $this->actingAs($u)->post(route('customer.refunds.store'), [
            'order_type' => 'flight', 'order_code' => $order->code, 'type' => 'pembatalan', 'amount' => 2000000,
            'reason' => 'Rombongan batal berangkat karena jadwal berubah', 'bank_name' => 'BCA', 'account_number' => '08123123', 'account_holder' => 'Maya',
        ])->assertSessionHasNoErrors();
        $refund = Refund::sole();

        $this->actingAs($this->ticketAdmin())->post(route('admin.refunds.update', $refund), [
            '_method' => 'put', 'action' => 'setujui', 'transfer_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();

        $refund->refresh();
        $this->assertSame('selesai', $refund->status);
        $this->assertSame(2000000, $refund->approved_amount);
        $this->assertNotNull($refund->transfer_proof_path);
        $this->assertSame('refund', $order->fresh()->status);
    }

    public function test_menyetujui_refund_tanpa_bukti_tetap_bisa(): void
    {
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $order = $this->ticketOrder($u, 1, 1000000, 90);
        $order->applyPayment(new Payment(['amount' => 1000000]));
        $this->actingAs($u)->post(route('customer.refunds.store'), [
            'order_type' => 'flight', 'order_code' => $order->code, 'type' => 'pembatalan', 'amount' => 1000000,
            'reason' => 'Rombongan batal berangkat karena jadwal berubah', 'bank_name' => 'BCA', 'account_number' => '08123123', 'account_holder' => 'Maya',
        ]);
        $this->actingAs($this->ticketAdmin())->put(route('admin.refunds.update', Refund::sole()), ['action' => 'setujui'])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', Refund::sole()->status);
    }

    public function test_histori_keberangkatan_dihapus_otomatis_sesuai_pengaturan(): void
    {
        $admin = $this->ticketAdmin();
        $pkg = $this->package('Umrah Lama', 30000000);
        $empty = $pkg->departures()->create(['departure_date' => now()->addDays(20), 'return_date' => now()->addDays(28), 'quota' => 10]);
        $withBooking = $pkg->departures()->create(['departure_date' => now()->addDays(21), 'return_date' => now()->addDays(29), 'quota' => 10]);
        $this->actingAs(User::factory()->create())->post('/pesan/umrah', ['departure_id' => $withBooking->id, 'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => [['full_name' => 'Jaya', 'gender' => 'L', 'birth_date' => '1990-01-01']]])->assertSessionHasNoErrors();

        $this->travel(23)->days();
        // bawaan: tidak dihapus otomatis
        $this->actingAs($admin)->get(route('admin.departures.index', ['rentang' => 'lalu']))->assertInertia(fn (Assert $p) => $p
            ->has('departures.data', 2)->where('retention', 0)->where('departures.data.0.purge_at', null));

        // pilih 1 minggu → hitung mundur tampil (berangkat + 7 hari)
        $this->actingAs($admin)->post(route('admin.departures.retention'), ['days' => 7])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('admin.departures.index', ['rentang' => 'lalu']))->assertInertia(fn (Assert $p) => $p
            ->where('retention', 7)->where('departures.data.1.purge_at', $empty->departure_date->copy()->addDays(7)->startOfDay()->toIso8601String()));

        $this->travel(6)->days();
        $this->artisan('departures:prune-history')->assertSuccessful();
        $this->assertNull(PackageDeparture::find($empty->id), 'jadwal tanpa pesanan dihapus');
        $this->assertNotNull($withBooking->fresh()->history_hidden_at, 'jadwal berpesanan disembunyikan saja');
        $this->assertSame(1, Booking::count(), 'pesanan jamaah tetap aman');
        $this->actingAs($admin)->get(route('admin.departures.index', ['rentang' => 'lalu']))->assertInertia(fn (Assert $p) => $p->has('departures.data', 0));

        $this->actingAs($admin)->post(route('admin.departures.retention'), ['days' => 3])->assertSessionHasErrors('days');
        $this->assertSame(7, DepartureHistory::retentionDays());
    }

    public function test_hapus_histori_manual_hanya_untuk_yang_sudah_lewat(): void
    {
        $admin = $this->ticketAdmin();
        $pkg = $this->package('Umrah', 30000000);
        $d = $pkg->departures()->create(['departure_date' => now()->addDays(5), 'return_date' => now()->addDays(13), 'quota' => 10]);

        $this->actingAs($admin)->post(route('admin.departures.forget', $d))->assertStatus(422);
        $this->travel(6)->days();
        $this->actingAs($admin)->post(route('admin.departures.forget', $d))->assertSessionHasNoErrors();
        $this->assertNull(PackageDeparture::find($d->id));
    }

    public function test_harga_rute_boleh_diketik_dengan_titik_ribuan_dan_pesan_error_berbahasa_indonesia(): void
    {
        $admin = $this->ticketAdmin();
        $airline = Airline::create(['name' => 'cobak cobak']);

        $this->actingAs($admin)->post(route('admin.crud.store', 'rute-tiket'), [
            'airline_id' => $airline->id, 'origin_country' => 'Indonesia', 'destination_code' => 'KUL', 'price_oneway' => '15.000.000', 'price_pp' => '20.000.000', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $r = FlightRoute::sole();
        $this->assertSame([15000000, 20000000], [$r->price_oneway, $r->price_pp]);

        $this->actingAs($admin)->post(route('admin.crud.store', 'rute-tiket'), ['airline_id' => $airline->id, 'origin_country' => 'Indonesia', 'destination_code' => 'KUL'])
            ->assertSessionHasErrors(['price_oneway' => 'Perkiraan harga sekali jalan per penumpang wajib diisi.']);
    }

    public function test_maskapai_baru_langsung_tampil_di_halaman_tiket(): void
    {
        Airline::create(['name' => 'Garuda Indonesia']);

        $this->get(route('flights.index'))->assertInertia(fn (Assert $p) => $p->has('airlines', 1)
            ->where('airlines.0.name', 'Garuda Indonesia')->where('airlines.0.has_routes', false)
            ->where('airlines.0.logo', '/images/airlines/garuda-indonesia.webp')->has('routes', 0));
    }
}
