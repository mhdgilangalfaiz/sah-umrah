<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Flight;
use App\Models\FlightOrder;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Pesanan yang melewati batas pelunasan (tiket H-30, umrah H-30) tidak dibatalkan:
 * ditandai "terlambat" untuk admin & jamaah, dan jamaah diingatkan setiap hari sampai lunas.
 */
class OverdueSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->buyer = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function flightOrderWithDp(): FlightOrder
    {
        $flight = Flight::create([
            'airline' => 'Batik Air Malaysia', 'flight_number' => 'OD 361', 'origin_code' => 'KNO', 'origin_city' => 'Medan',
            'destination_code' => 'JED', 'destination_city' => 'Jeddah', 'depart_at' => now()->addDays(90), 'arrive_at' => now()->addDays(90)->addHours(13),
            'price' => 10000000, 'seats_available' => 20,
        ]);
        $this->actingAs($this->buyer)->post(route('checkout.flight.store'), [
            'flight_id' => $flight->id, 'seats' => 2, 'buyer_type' => 'perorangan', 'bill_name' => 'Budi',
            'contact_email' => 'budi@contoh.test', 'contact_phone' => '081200000000', 'agree' => true,
        ])->assertSessionHasNoErrors();
        $order = FlightOrder::firstOrFail();
        $order->applyPayment(new Payment(['amount' => 6000000])); // DP → cicilan berjalan

        return $order->fresh();
    }

    public function test_tiket_lewat_batas_pelunasan_ditandai_terlambat_tanpa_dibatalkan(): void
    {
        $order = $this->flightOrderWithDp();
        $this->assertSame('cicilan_berjalan', $order->status);
        $this->assertFalse($order->isOverdue());

        $order->update(['settlement_due_at' => now()->subDay()]);
        $order->refresh();
        $this->assertTrue($order->isOverdue());
        $this->assertSame(1, FlightOrder::overdue()->count());

        // tidak ikut dibatalkan oleh pembersihan otomatis
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('cicilan_berjalan', $order->fresh()->status);

        // admin: filter "Terlambat bayar", tanda di daftar & detail, hitungan di dashboard
        $this->actingAs($this->admin)->get(route('admin.flight-orders.index', ['terlambat' => 1]))
            ->assertInertia(fn ($p) => $p->has('orders.data', 1)->where('orders.data.0.overdue', true));
        $this->actingAs($this->admin)->get(route('admin.flight-orders.show', $order))->assertInertia(fn ($p) => $p->where('overdue', true));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertInertia(fn ($p) => $p->where('stats.overdue_flights', 1));

        // jamaah: peringatan di halaman pesanan & daftar pesanan
        $this->actingAs($this->buyer)->get(route('customer.flight-orders.show', $order))->assertInertia(fn ($p) => $p->where('overdue', true));
        $this->actingAs($this->buyer)->get(route('customer.flight-orders.index'))->assertInertia(fn ($p) => $p->where('orders.data.0.overdue', true));

        // lunas → tanda terlambat hilang
        $order->applyPayment(new Payment(['amount' => 14000000]));
        $this->assertFalse($order->fresh()->isOverdue());
        $this->assertSame(0, FlightOrder::overdue()->count());
    }

    public function test_pengingat_terlambat_tiket_dikirim_sekali_per_hari(): void
    {
        $order = $this->flightOrderWithDp();
        $order->update(['settlement_due_at' => now()->subDays(2)]);

        $this->artisan('reminders:installments')->assertSuccessful();
        $this->artisan('reminders:installments')->assertSuccessful(); // cron berjalan dua kali di hari yang sama

        Notification::assertSentToTimes($this->buyer, SystemNotification::class, 2); // 1× "pesanan dibuat" + 1× pengingat terlambat
        Notification::assertSentTo($this->buyer, SystemNotification::class, fn ($n) => str_contains($n->title, 'Wajib Pelunasan Tiket')
            && $n->level === 'danger' && str_contains($n->message, 'Rp14.000.000'));
        Notification::assertSentTo($this->admin, SystemNotification::class, fn ($n) => str_contains($n->title, 'pesanan tiket terlambat bayar'));

        // keesokan harinya diingatkan lagi
        $this->travel(1)->days();
        $this->artisan('reminders:installments')->assertSuccessful();
        Notification::assertSentToTimes($this->buyer, SystemNotification::class, 3);
    }

    public function test_umrah_terlambat_mulai_sehari_setelah_batas_h30(): void
    {
        $pkg = Package::create(['name' => 'Paket Uji', 'slug' => 'paket-uji', 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => 30000000, 'price_triple' => 32000000, 'price_double' => 35000000, 'min_deposit' => 3000000]);
        $dep = $pkg->departures()->create(['departure_date' => now()->addDays(150), 'return_date' => now()->addDays(158), 'quota' => 20]);
        $this->actingAs($this->buyer)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'cicilan', 'agree' => true,
            'passengers' => [['full_name' => 'Jamaah 1', 'gender' => 'L', 'birth_date' => '1980-01-01']]])->assertSessionHasNoErrors();
        $b = Booking::firstOrFail();
        $b->update(['status' => 'cicilan_berjalan', 'paid_amount' => 3000000]);

        $b->update(['payment_deadline' => today()]); // hari batas pelunasan: masih boleh bayar
        $this->assertFalse($b->fresh()->isOverdue());
        $this->assertSame(0, Booking::overdue()->count());

        $b->update(['payment_deadline' => today()->subDay()]);
        $this->assertTrue($b->fresh()->isOverdue());
        $this->assertSame(1, Booking::overdue()->count());

        $this->actingAs($this->buyer)->get(route('customer.bookings.index'))->assertInertia(fn ($p) => $p->where('bookings.data.0.overdue', true));
        $this->actingAs($this->buyer)->get(route('customer.bookings.show', $b))->assertInertia(fn ($p) => $p->where('overdue', true));
        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['terlambat' => 1]))->assertInertia(fn ($p) => $p->has('bookings.data', 1));
    }

    public function test_umrah_lewat_h30_dapat_notifikasi_jatuh_tempo_wajib_pelunasan(): void
    {
        $pkg = Package::create(['name' => 'Paket Uji', 'slug' => 'paket-uji-h30', 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => 30000000, 'price_triple' => 32000000, 'price_double' => 35000000, 'min_deposit' => 3000000]);
        $dep = $pkg->departures()->create(['departure_date' => now()->addDays(150), 'return_date' => now()->addDays(158), 'quota' => 20]);
        $this->actingAs($this->buyer)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'cicilan', 'agree' => true,
            'passengers' => [['full_name' => 'Jamaah 1', 'gender' => 'L', 'birth_date' => '1980-01-01']]])->assertSessionHasNoErrors();
        $b = Booking::firstOrFail();
        $this->assertSame($dep->departure_date->copy()->subDays(30)->toDateString(), $b->payment_deadline->toDateString());

        $b->update(['status' => 'cicilan_berjalan', 'paid_amount' => 3000000, 'payment_deadline' => today()->subDays(2)]);
        $this->artisan('reminders:installments')->assertSuccessful();

        Notification::assertSentTo($this->buyer, SystemNotification::class, fn ($n) => str_contains($n->title, 'Sudah Jatuh Tempo')
            && str_contains($n->title, 'Wajib Pelunasan') && str_contains($n->message, 'H-30') && str_contains($n->message, 'Rp27.000.000')
            && $n->level === 'danger');
        Notification::assertSentTo($this->admin, SystemNotification::class, fn ($n) => str_contains($n->title, 'pesanan umrah terlambat bayar'));
    }
}
