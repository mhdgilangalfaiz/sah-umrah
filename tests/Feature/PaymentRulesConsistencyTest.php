<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Flight;
use App\Models\FlightOrder;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\TicketOrders;
use Tests\TestCase;

/**
 * Aturan pembayaran disamakan dengan S&K: DP tiket 1×24 jam, pelunasan tiket H-30,
 * keberangkatan < H-30 wajib lunas, tunai yang menunggu verifikasi mencegah bayar dobel,
 * dan e-ticket hanya terbit setelah manifest diterima admin.
 */
class PaymentRulesConsistencyTest extends TestCase
{
    use RefreshDatabase, TicketOrders;

    private User $buyer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        config(['filesystems.private_disk' => 'local', 'payment.flight_hold_hours' => 24, 'payment.flight_settlement_days' => 30]);
        $this->buyer = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    /** Pengajuan tiket berangkat $daysAhead hari lagi, harga ditetapkan admin Rp10.000.000/seat */
    private function orderFlight(int $daysAhead, int $seats = 2): FlightOrder
    {
        return $this->ticketOrder($this->buyer, $seats, 10000000, $daysAhead);
    }

    public function test_tiket_jauh_hari_dp_ditahan_24_jam_dan_lunas_h30(): void
    {
        $order = $this->orderFlight(90);

        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $order->expires_at->timestamp, 60);
        $this->assertSame(now()->addDays(60)->toDateString(), $order->settlement_due_at->toDateString());
        $this->assertFalse($order->requiresFullPayment());
        $this->assertSame(6000000, $order->minimumPayment()); // DP 30% dari Rp20 jt
    }

    public function test_tiket_kurang_dari_30_hari_wajib_lunas_dalam_batas_bayar(): void
    {
        $order = $this->orderFlight(20);

        $this->assertTrue($order->requiresFullPayment());
        $this->assertSame($order->expires_at->timestamp, $order->settlement_due_at->timestamp);
        $this->assertSame(20000000, $order->minimumPayment()); // tidak bisa DP, harus seluruh tagihan

        // halaman pengajuan memberi tahu aturan H-30 sejak awal
        $this->actingAs($this->buyer)->get(route('checkout.flight', ['rute' => \App\Models\FlightRoute::first()->id]))
            ->assertInertia(fn ($p) => $p->where('settlementDays', 30)->where('dpPercent', 30));
    }

    public function test_tunai_menunggu_verifikasi_mengurangi_nominal_bayar_online(): void
    {
        $pkg = Package::create(['name' => 'Paket Uji', 'slug' => 'paket-uji', 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => 30000000, 'price_triple' => 32000000, 'price_double' => 35000000, 'min_deposit' => 3000000]);
        $dep = $pkg->departures()->create(['departure_date' => now()->addDays(150), 'return_date' => now()->addDays(158), 'quota' => 20]);
        $this->actingAs($this->buyer)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => [['full_name' => 'Jamaah 1', 'gender' => 'L', 'birth_date' => '1980-01-01']]])->assertSessionHasNoErrors();
        $b = Booking::firstOrFail();

        // VA aktif untuk seluruh tagihan, lalu jamaah memilih bayar tunai di kantor
        $pay = fn (int $amount) => $this->actingAs($this->buyer)->post(route('payments.store'), [
            'payable_type' => 'booking', 'code' => $b->code, 'method' => 'va_bsi', 'amount' => $amount, 'idempotency_key' => (string) Str::uuid(),
        ]);
        $pay(30000000)->assertSessionHasNoErrors();
        $va = Payment::where('method', 'va_bsi')->firstOrFail();

        $this->actingAs($this->buyer)->post(route('customer.bookings.cash', $b), [
            'amount' => 30000000, 'paid_date' => today()->toDateString(), 'receipt' => UploadedFile::fake()->image('kwitansi.jpg'),
        ])->assertSessionHasNoErrors();

        // VA lama dinonaktifkan dan VA baru ditolak → tidak bisa bayar dobel
        $this->assertNotSame('menunggu_pembayaran', $va->fresh()->status);
        $pay(30000000)->assertSessionHasErrors('amount');
        $this->assertSame(1, Payment::where('method', 'va_bsi')->count());

        $box = \App\Http\Controllers\Customer\OrderController::payBox($b->fresh(), 'booking');
        $this->assertSame(0, $box['outstanding']);
        $this->assertSame(30000000, $box['pending_cash']);
        $this->assertFalse($box['can_pay']);
    }

    public function test_eticket_hanya_terbit_setelah_manifest_diterima(): void
    {
        $order = $this->orderFlight(90);
        $order->applyPayment(new Payment(['amount' => 20000000]));
        $this->assertSame('dibayar', $order->fresh()->status);

        $issue = fn () => $this->actingAs($this->admin)->post(route('admin.flight-orders.issue', $order), [
            'pnr' => 'ABC123', 'file' => UploadedFile::fake()->create('eticket.pdf', 50, 'application/pdf'),
        ]);

        $issue()->assertSessionHasErrors('pnr'); // manifest belum diunggah
        $order->update(['manifest_uploaded_at' => now()]);
        $issue()->assertSessionHasErrors('pnr'); // diunggah tapi belum diterima admin
        $this->assertSame('dibayar', $order->fresh()->status);

        $order->update(['manifest_accepted_at' => now(), 'manifest_accepted_by' => $this->admin->id]);
        $issue()->assertSessionHasNoErrors();
        $this->assertSame('tiket_terbit', $order->fresh()->status);
    }
}
