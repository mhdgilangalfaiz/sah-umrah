<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Flight;
use App\Models\FlightOrder;
use App\Models\Package;
use App\Models\PackageDeparture;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Payment\SimulatorGateway;
use App\Support\SafeHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integritas uang masuk: webhook yang gagal diproses tidak boleh hilang, dana untuk pesanan yang sudah ditutup
 * atau melebihi tagihan tidak boleh mengubah pesanan, dan refund dana kelebihan tidak mengurangi total dibayar.
 */
class PaymentIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private static bool $failOnce = false;

    private function admin(): User
    {
        $a = User::factory()->create();
        $a->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $a;
    }

    private function departure(int $price = 10000000): PackageDeparture
    {
        $p = Package::create([
            'name' => 'Paket Uji', 'slug' => 'paket-uji-'.Str::random(4), 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => $price, 'price_triple' => $price, 'price_double' => $price, 'min_deposit' => 3000000,
        ]);

        return $p->departures()->create(['departure_date' => now()->addDays(120), 'return_date' => now()->addDays(128), 'quota' => 10]);
    }

    private function book(User $u, PackageDeparture $d, string $scheme = 'lunas'): Booking
    {
        $this->actingAs($u)->post('/pesan/umrah', [
            'departure_id' => $d->id, 'room_type' => 'quad', 'scheme' => $scheme, 'agree' => true,
            'passengers' => [['full_name' => 'Jaya', 'gender' => 'L', 'birth_date' => '1990-01-01']],
        ])->assertSessionHasNoErrors();

        return Booking::latest('id')->first();
    }

    private function pay(User $u, string $type, string $code, ?int $amount = null): Payment
    {
        $this->actingAs($u)->post('/bayar', [
            'payable_type' => $type, 'code' => $code, 'method' => 'va_bsi', 'amount' => $amount, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        return Payment::latest('id')->first();
    }

    private function webhook(Payment $p, ?string $eventId = null)
    {
        $payload = SimulatorGateway::payloadFor($p);
        if ($eventId) $payload['event_id'] = $eventId;
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/payment/simulator', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_SIMULATOR_SIGNATURE' => SimulatorGateway::sign($body),
        ], $body);
    }

    public function test_webhook_yang_gagal_diproses_bisa_dikirim_ulang_dan_tidak_hilang(): void
    {
        $u = User::factory()->create();
        $b = $this->book($u, $this->departure());
        $p = $this->pay($u, 'booking', $b->code);

        // gangguan sesaat (mis. koneksi DB putus) tepat saat pembayaran ditandai lunas
        self::$failOnce = true;
        Payment::updating(function (Payment $payment) {
            if (self::$failOnce && $payment->status === 'dibayar') {
                self::$failOnce = false;
                throw new \RuntimeException('gangguan sementara');
            }
        });

        $this->webhook($p, 'evt-retry-1')->assertStatus(500);
        $this->assertSame('menunggu_pembayaran', $p->fresh()->status);
        $this->assertSame(0, WebhookEvent::where('event_id', 'simulator:evt-retry-1')->count(), 'event yang gagal tidak boleh tercatat');

        // gateway mengirim ulang event yang sama → diproses, bukan "duplikat"
        $this->webhook($p, 'evt-retry-1')->assertOk()->assertJson(['result' => 'dibayar']);
        $this->assertSame('lunas', $b->fresh()->status);
        $this->webhook($p, 'evt-retry-1')->assertOk()->assertJson(['result' => 'duplikat']);
    }

    public function test_dana_masuk_setelah_booking_kedaluwarsa_tidak_menghidupkan_pesanan(): void
    {
        $u = User::factory()->create();
        $dep = $this->departure();
        $b = $this->book($u, $dep);
        $p = $this->pay($u, 'booking', $b->code);

        $this->travel(25)->hours();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('kedaluwarsa', $b->fresh()->status);

        // callback gateway terlambat datang
        $this->webhook($p)->assertOk();

        $b->refresh();
        $this->assertSame('kedaluwarsa', $b->status);
        $this->assertSame(0, $b->paid_amount);
        $this->assertFalse($b->seats_confirmed);
        $this->assertSame(0, $dep->fresh()->held);
        $this->assertSame(0, $dep->fresh()->booked, 'kursi tidak boleh terhitung tanpa kuota');
        $refund = Refund::where('refundable_id', $b->id)->sole();
        $this->assertTrue($refund->excess_payment);
        $this->assertSame(10000000, $refund->requested_amount);
    }

    public function test_kelebihan_dari_sisa_tagihan_tidak_menambah_total_dibayar(): void
    {
        $u = User::factory()->create();
        $b = $this->book($u, $this->departure());
        $p = $this->pay($u, 'booking', $b->code);
        // nominal transaksi lebih besar dari sisa tagihan (mis. invoice direvisi turun setelah VA dibuat)
        $b->update(['total_amount' => 9000000]);

        $this->webhook($p)->assertOk();

        $b->refresh();
        $this->assertSame(9000000, $b->paid_amount);
        $this->assertSame('lunas', $b->status);
        $this->assertSame(1000000, Refund::where('refundable_id', $b->id)->where('excess_payment', true)->sole()->requested_amount);
    }

    public function test_menyetujui_refund_dana_ganda_tidak_membuat_pesanan_lunas_kembali_berutang(): void
    {
        $u = User::factory()->create();
        $b = $this->book($u, $this->departure());
        $p1 = $this->pay($u, 'booking', $b->code);
        $p2 = Payment::create(array_merge($p1->only('user_id', 'payable_type', 'payable_id', 'amount', 'method', 'gateway', 'expires_at'), [
            'code' => 'PAY-DUP-9', 'status' => 'menunggu_pembayaran', 'idempotency_key' => 'dup9',
        ]));
        $this->webhook($p1)->assertOk();
        $this->webhook($p2)->assertOk();
        $refund = Refund::where('refundable_id', $b->id)->sole();

        $this->actingAs($this->admin())->put(route('admin.refunds.update', $refund), ['action' => 'setujui', 'approved_amount' => 10000000])
            ->assertSessionHasNoErrors();

        $b->refresh();
        $this->assertSame('disetujui', $refund->fresh()->status);
        $this->assertSame('lunas', $b->status);
        $this->assertSame(10000000, $b->paid_amount);
        $this->assertSame(0, $b->outstandingAmount());
    }

    public function test_kata_ganda_di_alasan_pelanggan_tidak_melewati_batas_refund(): void
    {
        $u = User::factory()->create();
        $b = $this->book($u, $this->departure(), 'cicilan');
        $this->webhook($this->pay($u, 'booking', $b->code, 3000000))->assertOk();

        $this->actingAs($u)->post(route('customer.refunds.store'), [
            'order_type' => 'booking', 'order_code' => $b->code, 'type' => 'refund', 'amount' => 3000000,
            'reason' => 'Saya melakukan pembayaran ganda, mohon dikembalikan', 'bank_name' => 'BSI', 'account_number' => '1234567890', 'account_holder' => 'Jaya',
            'proof' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasNoErrors();
        $refund = Refund::latest('id')->first();
        $this->assertFalse($refund->excess_payment);

        // nominal dari admin diabaikan: yang disetujui maksimal dana yang benar-benar dibayar
        $this->actingAs($this->admin())->put(route('admin.refunds.update', $refund), ['action' => 'setujui', 'approved_amount' => 50000000]);
        $this->assertSame(3000000, $refund->fresh()->approved_amount);
    }

    public function test_pembatalan_tiket_lewat_refund_mengembalikan_seat_dan_menonaktifkan_va(): void
    {
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $flight = Flight::create([
            'airline' => 'Uji Air', 'flight_number' => 'UA 1', 'origin_code' => 'KNO', 'origin_city' => 'Medan',
            'destination_code' => 'JED', 'destination_city' => 'Jeddah', 'depart_at' => now()->addMonths(3), 'arrive_at' => now()->addMonths(3)->addHours(13),
            'price' => 1000000, 'seats_available' => 20,
        ]);
        $this->actingAs($u)->post(route('checkout.flight.store'), [
            'flight_id' => $flight->id, 'seats' => 5, 'buyer_type' => 'perorangan', 'bill_name' => 'Jaya',
            'contact_email' => 'jaya@gmail.com', 'contact_phone' => '0812', 'agree' => true,
        ])->assertSessionHasNoErrors();
        $order = FlightOrder::latest('id')->first();
        $this->assertSame(15, $flight->fresh()->seats_available);

        $this->webhook($this->pay($u, 'flight', $order->code, 2000000))->assertOk(); // DP
        $pending = $this->pay($u, 'flight', $order->code, 1000000);                  // cicilan berikutnya belum dibayar

        $this->actingAs($u)->post(route('customer.refunds.store'), [
            'order_type' => 'flight', 'order_code' => $order->code, 'type' => 'pembatalan', 'amount' => 2000000,
            'reason' => 'Jadwal keberangkatan rombongan berubah total', 'bank_name' => 'BSI', 'account_number' => '1234567890', 'account_holder' => 'Jaya',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->put(route('admin.refunds.update', Refund::latest('id')->first()), ['action' => 'setujui', 'approved_amount' => 2000000])
            ->assertSessionHasNoErrors();

        $this->assertSame('refund', $order->fresh()->status);
        $this->assertSame(20, $flight->fresh()->seats_available, 'seat kembali ke stok');
        $this->assertSame('gagal', $pending->fresh()->status, 'VA yang masih aktif dinonaktifkan');
    }

    public function test_html_konten_admin_dibersihkan_dari_skrip(): void
    {
        $tags = '<p><a><img><strong>';
        $out = SafeHtml::clean('<p onclick="x()">Halo <strong>jamaah</strong></p><img src="x" onerror="alert(1)"><a href="javascript:alert(1)">a</a>'
            .'<a href=" java&#x09;script:alert(1)">b</a><a href="https://sah.test/paket" target="_blank">c</a><img src="/storage/a.jpg" alt="Ka\'bah"><script>alert(1)</script>', $tags);

        $this->assertStringNotContainsString('onclick', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsStringIgnoringCase('javascript', $out);
        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringContainsString('<strong>jamaah</strong>', $out);
        $this->assertStringContainsString('href="https://sah.test/paket"', $out);
        $this->assertStringContainsString('rel="noopener noreferrer"', $out);
        $this->assertStringContainsString('src="/storage/a.jpg"', $out);
        $this->assertSame('Teks biasa — tanpa tag', SafeHtml::clean('Teks biasa — tanpa tag', $tags));
    }
}
