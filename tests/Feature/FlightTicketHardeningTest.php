<?php

namespace Tests\Feature;

use App\Models\FlightOrder;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TicketOrders;
use Tests\TestCase;

/** Audit backend 19/12/2026: celah pada alur pengajuan tiket */
class FlightTicketHardeningTest extends TestCase
{
    use RefreshDatabase, TicketOrders;

    private function buyer(): User
    {
        return User::factory()->create(['profile_completed_at' => now()]);
    }

    private function payload(int $routeId, array $over = []): array
    {
        return array_merge(['flight_route_id' => $routeId, 'origin_code' => 'KNO', 'depart_date' => now()->addDays(30)->toDateString(), 'pax_count' => 1,
            'buyer_type' => 'perorangan', 'bill_name' => 'Jaya', 'contact_email' => 'jaya@gmail.com', 'contact_phone' => '0812', 'agree' => true], $over);
    }

    public function test_kota_asal_tidak_boleh_sama_dengan_tujuan(): void
    {
        $route = $this->ticketRoute(800000, null, 'CGK');

        $this->actingAs($this->buyer())->post(route('checkout.flight.store'), $this->payload($route->id, ['origin_code' => 'CGK']))
            ->assertSessionHasErrors(['origin_code' => 'Kota asal tidak boleh sama dengan kota tujuan.']);
        $this->assertSame(0, FlightOrder::count());
    }

    public function test_pengajuan_terbuka_dibatasi_per_akun(): void
    {
        $route = $this->ticketRoute();
        $u = $this->buyer();
        for ($i = 0; $i < FlightOrder::MAX_OPEN_REQUESTS; $i++) {
            $this->requestTicket($u, [], $route);
        }

        $this->actingAs($u)->post(route('checkout.flight.store'), $this->payload($route->id))->assertSessionHasErrors('flight_route_id');
        $this->assertSame(FlightOrder::MAX_OPEN_REQUESTS, FlightOrder::count());
    }

    public function test_pelanggan_bisa_membatalkan_pengajuan_dan_invoice_belum_dibayar(): void
    {
        $u = $this->buyer();
        $request = $this->requestTicket($u, [], $this->ticketRoute());
        $this->actingAs($u)->post(route('customer.flight-orders.cancel', $request))->assertRedirect(route('customer.flight-orders.index'));
        $this->assertSame('dibatalkan', $request->fresh()->status);

        $priced = $this->ticketOrder($u, 2, 1000000, 60);
        $this->actingAs($u)->post(route('customer.flight-orders.cancel', $priced))->assertRedirect();
        $this->assertSame('dibatalkan', $priced->fresh()->status);
        $this->assertSame('batal', $priced->invoices()->first()->status);
    }

    public function test_pesanan_yang_sudah_dibayar_atau_milik_orang_lain_tidak_bisa_dibatalkan(): void
    {
        $u = $this->buyer();
        $paid = $this->ticketOrder($u, 2, 1000000, 60);
        $paid->applyPayment(new Payment(['amount' => 600000]));

        $this->actingAs($u)->post(route('customer.flight-orders.cancel', $paid))->assertStatus(422);
        $this->assertSame('cicilan_berjalan', $paid->fresh()->status);

        $other = $this->requestTicket($this->buyer(), [], $this->ticketRoute());
        $this->actingAs($u)->post(route('customer.flight-orders.cancel', $other))->assertNotFound(); // milik orang lain: disamarkan sebagai tidak ada
        $this->assertSame(FlightOrder::REQUESTED, $other->fresh()->status);
    }

    public function test_admin_tidak_bisa_menggeser_berangkat_melewati_tanggal_pulang(): void
    {
        $order = $this->requestTicket($this->buyer(), ['round_trip' => true, 'depart_date' => now()->addDays(20)->toDateString(), 'return_date' => now()->addDays(25)->toDateString()],
            $this->ticketRoute(800000, 1500000));

        $this->actingAs($this->ticketAdmin())->post(route('admin.flight-orders.price', $order), ['unit_price' => 1500000, 'pax_count' => 1, 'depart_date' => now()->addDays(30)->toDateString()])
            ->assertSessionHasErrors('return_date');
        $this->assertSame(FlightOrder::REQUESTED, $order->fresh()->status);
    }

    public function test_batas_bayar_tidak_melewati_hari_berangkat(): void
    {
        config(['payment.flight_hold_hours' => 72]);
        $order = $this->requestTicket($this->buyer(), [], $this->ticketRoute());
        $this->travelTo(now()->setTime(10, 0));

        $this->actingAs($this->ticketAdmin())->post(route('admin.flight-orders.price', $order), ['unit_price' => 1000000, 'pax_count' => 1, 'depart_date' => now()->addDay()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->expires_at->lte(now()->addDay()->startOfDay()));
    }

    public function test_pengingat_h1_hanya_untuk_yang_berangkat_besok(): void
    {
        Notification::fake();
        $u = $this->buyer();
        $soon = $this->ticketOrder($u, 1, 1000000, 10);
        $soon->applyPayment(new Payment(['amount' => 1000000]));
        $later = $this->ticketOrder($u, 1, 1000000, 40);
        $later->applyPayment(new Payment(['amount' => 1000000]));

        $this->travel(9)->days();
        $this->artisan('reminders:departures')->assertSuccessful();
        $this->assertCount(1, Notification::sent($u, SystemNotification::class, fn ($n) => str_starts_with($n->title, 'Besok Penerbangan Anda')));
        Notification::assertSentTo($u, SystemNotification::class, fn ($n) => $n->title === 'Besok Penerbangan Anda — '.$soon->code);
    }
}
