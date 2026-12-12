<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Flight;
use App\Models\FlightOrder;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Flights\FlightManifest;
use App\Services\Payment\SimulatorGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Masukan uji coba 10/12/2026: refund ganda pada pesanan yang sama, nominal refund dikunci sistem,
 * keterangan akhir pesanan batal/refund, kuota Umrah Private tanpa batas, notifikasi lunas & chat bantuan,
 * serta sapaan manifest dalam bahasa sehari-hari.
 */
class FeedbackFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $a = User::factory()->create();
        $a->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $a;
    }

    private function pay(User $u, string $type, string $code, ?int $amount = null): Payment
    {
        $this->actingAs($u)->post('/bayar', [
            'payable_type' => $type, 'code' => $code, 'method' => 'va_bsi', 'amount' => $amount, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        return Payment::latest('id')->first();
    }

    private function webhook(Payment $p)
    {
        $body = json_encode(SimulatorGateway::payloadFor($p));

        return $this->call('POST', '/webhooks/payment/simulator', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_SIMULATOR_SIGNATURE' => SimulatorGateway::sign($body),
        ], $body);
    }

    /** Pesanan tiket 5 seat yang sudah lunas (Rp5.000.000) */
    private function paidFlightOrder(User $u): FlightOrder
    {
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
        $this->webhook($this->pay($u, 'flight', $order->code, (int) $order->total_amount))->assertOk();

        return $order->fresh();
    }

    private function requestRefund(User $u, FlightOrder $o, int $amount)
    {
        return $this->actingAs($u)->post(route('customer.refunds.store'), [
            'order_type' => 'flight', 'order_code' => $o->code, 'type' => 'pembatalan', 'amount' => $amount,
            'reason' => 'Rombongan batal berangkat karena jadwal berubah', 'bank_name' => 'BSI', 'account_number' => '1234567890', 'account_holder' => 'Jaya',
        ]);
    }

    public function test_tiket_yang_sudah_direfund_tidak_bisa_direfund_lagi_dan_nominal_ditetapkan_sistem(): void
    {
        Storage::fake('local');
        config(['filesystems.private_disk' => 'local']);
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $admin = $this->admin();
        $order = $this->paidFlightOrder($u);
        $this->assertSame('dibayar', $order->status);

        // pelanggan mengajukan lebih kecil, admin mencoba mengetik nominal lain → sistem mengembalikan seluruh dana dibayar
        $this->requestRefund($u, $order, 1000000)->assertSessionHasNoErrors();
        $first = Refund::latest('id')->first();
        // pengajuan kedua yang sempat masuk sebelum keputusan (data lama) — dibuat langsung
        $second = $first->replicate()->fill(['code' => 'RF-UJI-2', 'status' => 'diajukan']);
        $second->save();

        $this->actingAs($admin)->put(route('admin.refunds.update', $first), ['action' => 'setujui', 'approved_amount' => 999])->assertSessionHasNoErrors();
        $this->assertSame(5000000, $first->fresh()->approved_amount);
        $this->assertSame('refund', $order->fresh()->status);

        // pengajuan kedua untuk pesanan yang sama tidak bisa disetujui
        $this->actingAs($admin)->put(route('admin.refunds.update', $second), ['action' => 'setujui'])->assertStatus(422);
        $this->assertSame('diajukan', $second->fresh()->status);

        // pelanggan tidak bisa mengajukan lagi & pesanan tidak muncul di daftar pilihan
        $this->requestRefund($u, $order, 5000000)->assertSessionHasErrors('order_code');
        $this->actingAs($u)->get(route('customer.refunds.index'))->assertInertia(fn ($p) => $p->where('eligible', []));

        // halaman pesanan berhenti dengan keterangan akhir
        $this->actingAs($u)->get(route('customer.flight-orders.show', $order))
            ->assertInertia(fn ($p) => $p->where('closure.state', 'refund_diproses')->where('closure.refund.amount', 5000000));

        $this->actingAs($admin)->put(route('admin.refunds.update', $first), ['action' => 'selesai', 'transfer_proof' => UploadedFile::fake()->image('tf.jpg')])
            ->assertSessionHasNoErrors();
        $this->actingAs($u)->get(route('customer.flight-orders.index'))
            ->assertInertia(fn ($p) => $p->where('orders.data.0.closure.state', 'dana_kembali')->where('orders.data.0.closure.label', 'Dibatalkan · Dana dikembalikan'));
    }

    public function test_kuota_nol_tanpa_batas_hanya_untuk_umrah_private(): void
    {
        $admin = $this->admin();
        $make = fn (string $cat) => Package::create([
            'name' => 'Paket '.$cat, 'slug' => 'paket-'.$cat.'-'.Str::random(4), 'type' => 'reguler', 'category' => $cat, 'duration_days' => 9,
            'price_quad' => 10000000, 'price_triple' => 10000000, 'price_double' => 10000000, 'min_deposit' => 3000000,
        ]);
        $dates = ['departure_date' => now()->addDays(120)->toDateString(), 'return_date' => now()->addDays(128)->toDateString(), 'quota' => 0, 'status' => 'open'];

        $grup = $make('grup');
        $this->actingAs($admin)->post(route('admin.departures.store', $grup), $dates)->assertSessionHasErrors('quota');

        $mandiri = $make('private');
        $this->actingAs($admin)->post(route('admin.departures.store', $mandiri), $dates)->assertSessionHasNoErrors();
        $dep = $mandiri->departures()->first();
        $this->assertTrue($dep->unlimited);

        $u = User::factory()->create();
        $this->actingAs($u)->post('/pesan/umrah', [
            'departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'lunas', 'agree' => true,
            'passengers' => collect(range(1, 6))->map(fn ($i) => ['full_name' => 'Anggota '.$i, 'gender' => 'L', 'birth_date' => '1990-01-01'])->all(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(6, Booking::latest('id')->first()->pax_count);
        $this->assertTrue($dep->fresh()->unlimited, 'tetap tanpa batas setelah ada pesanan');
    }

    public function test_pembayaran_lunas_dikirim_ke_email_admin(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $u = User::factory()->create(['profile_completed_at' => now()]);
        $order = $this->paidFlightOrder($u);

        Notification::assertSentTo($admin, SystemNotification::class, fn ($n, $channels) => str_starts_with($n->title, 'LUNAS — '.$order->code) && in_array('mail', $channels, true));
        // pelanggan tidak lagi diminta mengunggah bukti untuk VA/QRIS
        Notification::assertSentTo($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Pembayaran Diterima') && ! str_contains($n->message, 'unggah bukti'));
        $this->assertFalse(Payment::where('status', 'dibayar')->first()->needs_proof);
    }

    public function test_pelanggan_kembali_ke_chat_admin_disapa_dan_admin_diberi_tahu(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $u = User::factory()->create(['name' => 'Jaya Pratama']);
        $t = SupportTicket::create(['user_id' => $u->id, 'subject' => 'Bantuan', 'status' => 'ditangani', 'assigned_to' => $admin->id, 'last_message_at' => now()->subHours(2)]);
        $old = $t->messages()->create(['sender_type' => 'user', 'sender_id' => $u->id, 'message' => 'bagaimana jadwalnya']);
        $old->forceFill(['created_at' => now()->subHours(2)])->save();

        // membuka chatbox → sapaan otomatis (sekali saja, polling tidak mengulang)
        $this->actingAs($u)->getJson(route('chat.show'))->assertOk();
        $this->actingAs($u)->getJson(route('chat.show', ['after' => 1]))->assertOk();
        $this->actingAs($u)->getJson(route('chat.show'))->assertOk();
        $this->assertSame(1, $t->messages()->where('sender_type', 'bot')->where('message', 'like', "Assalamu'alaikum%")->count());

        // pesan pertama setelah kembali → admin diberi tahu (lonceng + email); pesan beruntun berikutnya tidak membanjiri
        $this->actingAs($u)->postJson(route('chat.send'), ['message' => 'hallo'])->assertOk();
        $this->actingAs($u)->postJson(route('chat.send'), ['message' => 'cek'])->assertOk();
        Notification::assertSentToTimes($admin, SystemNotification::class, 1);
        Notification::assertSentTo($admin, SystemNotification::class, fn ($n, $channels) => str_starts_with($n->title, 'Pelanggan butuh bantuan lagi') && in_array('mail', $channels, true));

        // admin membalas → pesan pelanggan berikutnya kembali memberi tahu admin
        $t->messages()->create(['sender_type' => 'admin', 'sender_id' => $admin->id, 'message' => 'hallo']);
        $this->actingAs($u)->postJson(route('chat.send'), ['message' => 'jadwal saya kapan?'])->assertOk();
        Notification::assertSentToTimes($admin, SystemNotification::class, 2);
    }

    public function test_manifest_memakai_sapaan_sehari_hari(): void
    {
        $order = new FlightOrder(['code' => 'SAH-T-UJI', 'pax_count' => 3]);
        $order->setRelation('flight', new Flight([
            'airline' => 'Uji Air', 'flight_number' => 'UA 1', 'origin_code' => 'KNO', 'origin_city' => 'Medan',
            'destination_code' => 'JED', 'destination_city' => 'Jeddah', 'depart_at' => now()->addMonths(3), 'arrive_at' => now()->addMonths(3)->addHours(13),
        ]));
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(app(FlightManifest::class)->template($order))->getActiveSheet();
        $this->assertSame('Sapaan', $sheet->getCell('B5')->getValue());
        $this->assertSame('"Bapak,Ibu,Abang,Kakak,Anak,Bayi"', $sheet->getCell('B7')->getDataValidation()->getFormula1());

        // isi manifest dengan sapaan sehari-hari → jenis kelamin terbaca dari sapaan bila kolomnya kosong
        $sheet->fromArray([['1', 'Abang', 'BUDI', ''], ['2', 'Kakak', 'SITI', ''], ['3', 'Bapak', 'AHMAD', 'Laki-laki']], null, 'A6');
        $path = tempnam(sys_get_temp_dir(), 'mf').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet->getParent()))->save($path);
        $rows = app(FlightManifest::class)->read(new UploadedFile($path, 'manifest.xlsx', null, null, true));

        $this->assertSame(['L', 'P', 'L'], array_column($rows, 'gender'));
        $this->assertSame('Abang', $rows[0]['title']);
    }
}
