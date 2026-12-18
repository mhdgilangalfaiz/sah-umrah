<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CashPaymentService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\SimulatorGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Audit pembayaran 18/12/2026: satu pembayaran tidak pernah tercatat dua kali, webhook gateway lain ditolak,
 * nominal tidak cocok memberi tahu admin, dan kwitansi tunai yang sudah diverifikasi tidak bisa "ditolak" belakangan.
 */
class PaymentRaceTest extends TestCase
{
    use RefreshDatabase;

    private User $jamaah;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->jamaah = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function booking(): Booking
    {
        $pkg = Package::create(['name' => 'Paket Uji', 'slug' => 'paket-uji', 'type' => 'reguler', 'duration_days' => 9,
            'price_quad' => 30000000, 'price_triple' => 0, 'price_double' => 0, 'min_deposit' => 3000000]);
        $dep = $pkg->departures()->create(['departure_date' => now()->addDays(150), 'return_date' => now()->addDays(158), 'quota' => 20]);
        $this->actingAs($this->jamaah)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'cicilan', 'agree' => true,
            'passengers' => [['full_name' => 'Jamaah 1', 'gender' => 'L', 'birth_date' => '1980-01-01']]])->assertSessionHasNoErrors();

        return Booking::firstOrFail();
    }

    private function webhook(string $gateway, Payment $p, ?int $amount = null)
    {
        $body = json_encode(['event_id' => 'evt-'.uniqid(), 'external_id' => $p->code, 'amount' => $amount ?? (int) $p->amount, 'status' => 'PAID']);

        return $this->call('POST', route('webhooks.payment', $gateway), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIMULATOR_SIGNATURE' => SimulatorGateway::sign($body)], $body);
    }

    public function test_satu_pembayaran_tidak_pernah_tercatat_dua_kali(): void
    {
        $b = $this->booking();
        $svc = app(PaymentService::class);
        $p = $svc->create($b, $this->jamaah, 'va_bsi', 5_000_000);

        $this->webhook('simulator', $p)->assertOk();
        // jalur kedua (mis. tombol "Cek gateway" admin) memanggil markPaid dengan objek lama yang masih "menunggu"
        $stale = Payment::find($p->id)->forceFill(['status' => 'menunggu_pembayaran']);
        DB::transaction(fn () => $svc->markPaid($stale));
        // webhook yang sama dikirim ulang dengan event_id baru
        $this->webhook('simulator', $p)->assertOk();

        $this->assertSame(5_000_000, $b->fresh()->paid_amount, 'dana 5 juta hanya boleh tercatat sekali');
    }

    public function test_webhook_dari_gateway_lain_tidak_melunasi_transaksi(): void
    {
        $b = $this->booking();
        $p = app(PaymentService::class)->create($b, $this->jamaah, 'va_bsi', 5_000_000);
        $p->update(['gateway' => 'xendit']); // transaksi VA Xendit

        $this->webhook('simulator', $p)->assertOk()->assertJson(['result' => 'gateway_tidak_cocok']);
        $this->assertSame(0, $b->fresh()->paid_amount);
        $this->assertSame('menunggu_pembayaran', $p->fresh()->status);
    }

    public function test_nominal_webhook_tidak_cocok_tidak_dicatat_dan_admin_diberi_tahu(): void
    {
        $b = $this->booking();
        $p = app(PaymentService::class)->create($b, $this->jamaah, 'va_bsi', 5_000_000);

        $this->webhook('simulator', $p, 50_000_000)->assertOk()->assertJson(['result' => 'nominal_tidak_cocok']);
        $this->assertSame(0, $b->fresh()->paid_amount);
        Notification::assertSentTo($this->admin, \App\Notifications\SystemNotification::class,
            fn ($n) => str_contains($n->toArray($this->admin)['title'] ?? '', 'nominal pembayaran tidak cocok'));
    }

    public function test_kwitansi_tunai_yang_sudah_diverifikasi_tidak_bisa_ditolak(): void
    {
        $b = $this->booking();
        $this->actingAs($this->jamaah)->post(route('customer.bookings.cash', $b), [
            'amount' => 3_000_000, 'paid_date' => today()->toDateString(), 'receipt' => UploadedFile::fake()->image('kwitansi.jpg'),
        ])->assertSessionHasNoErrors();
        $p = Payment::where('method', 'tunai')->firstOrFail();
        $stale = Payment::find($p->id); // admin lain membuka halaman sebelum diverifikasi

        $cash = app(CashPaymentService::class);
        $cash->approve($p, $this->admin);

        try {
            $cash->reject($stale, $this->admin, 'Kwitansi buram');
            $this->fail('penolakan setelah verifikasi harus ditolak');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame('dibayar', $p->fresh()->status);
        $this->assertSame(3_000_000, $b->fresh()->paid_amount);
    }
}
