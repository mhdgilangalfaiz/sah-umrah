<?php

namespace Tests\Feature;

use App\Models\Flight;
use App\Models\FlightOrder;
use App\Models\FlightRoute;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TicketOrders;
use Tests\TestCase;

/**
 * Alur tiket baru (18/12/2026): admin hanya mengisi maskapai + rute & harga perkiraan (tanpa seat),
 * pelanggan mengajukan, admin menetapkan harga final, lalu alur bayar → manifest → e-ticket berjalan seperti biasa.
 */
class FlightTicketRequestTest extends TestCase
{
    use RefreshDatabase, TicketOrders;

    private function buyer(): User
    {
        return User::factory()->create(['profile_completed_at' => now()]);
    }

    public function test_halaman_tiket_menampilkan_rute_aktif_saja_dengan_logo_dan_harga(): void
    {
        $this->ticketRoute(800000, 1500000, 'KUL', 'Indonesia', 'Batik Air Malaysia');
        $off = $this->ticketRoute(900000, null, 'BKK', 'Indonesia', 'AirAsia');
        $off->update(['is_active' => false]);

        $this->get(route('flights.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Public/Flights')
            ->has('routes', 1)
            ->where('routes.0.destination_code', 'KUL')
            ->where('routes.0.price_oneway', 800000)
            ->where('routes.0.price_pp', 1500000)
            ->where('routes.0.logo', '/images/airlines/batik-air.webp')
            ->has('airlines', 2)->where('airlines.0.has_routes', true)->where('airlines.1.has_routes', false)
            ->where('minDate', now()->addDays(7)->toDateString()));
    }

    public function test_langkah_dua_menampilkan_pilihan_dan_bandara_asal_sesuai_negara(): void
    {
        $route = $this->ticketRoute(800000, 1500000, 'KUL');
        $berangkat = now()->addDays(20)->toDateString();

        $this->actingAs($this->buyer())->get(route('checkout.flight', ['rute' => $route->id, 'dari' => 'CGK', 'berangkat' => $berangkat, 'pulang' => now()->addDays(25)->toDateString(), 'penumpang' => 3]))
            ->assertOk()->assertInertia(fn (Assert $p) => $p->component('Checkout/Flight')
                ->where('initial.origin_code', 'CGK')
                ->where('initial.depart_date', $berangkat)
                ->where('initial.round_trip', true)
                ->where('initial.pax_count', 3)
                ->where('origins', fn ($o) => collect($o)->every(fn ($a) => \App\Support\Airports::country($a['code']) === 'Indonesia')));

        // bandara luar negara asal rute → diganti bandara pertama negara tsb; rute tidak ada → kembali ke halaman tiket
        $this->get(route('checkout.flight', ['rute' => $route->id, 'dari' => 'BKK']))->assertInertia(fn (Assert $p) => $p->where('initial.origin_code', 'KNO'));
        $this->get(route('checkout.flight', ['rute' => 999]))->assertRedirect(route('flights.index'));
    }

    public function test_pengajuan_divalidasi_di_server(): void
    {
        $route = $this->ticketRoute(800000, null, 'KUL');
        $u = $this->buyer();
        $base = ['flight_route_id' => $route->id, 'origin_code' => 'KNO', 'depart_date' => now()->addDays(30)->toDateString(), 'pax_count' => 2,
            'buyer_type' => 'perorangan', 'bill_name' => 'Jaya', 'contact_email' => 'jaya@gmail.com', 'contact_phone' => '0812', 'agree' => true];
        $post = fn (array $over) => $this->actingAs($u)->post(route('checkout.flight.store'), array_merge($base, $over));

        $post(['depart_date' => now()->addDays(6)->toDateString()])->assertSessionHasErrors('depart_date');   // < 1 minggu
        $post(['origin_code' => 'BKK'])->assertSessionHasErrors('origin_code');                                  // asal di luar Indonesia
        $post(['round_trip' => true, 'return_date' => null])->assertSessionHasErrors('return_date');            // PP tanpa tgl pulang
        $post(['round_trip' => true, 'return_date' => now()->addDays(29)->toDateString()])->assertSessionHasErrors('return_date');
        $route->update(['is_active' => false]);
        $post([])->assertSessionHasErrors('flight_route_id');
        $this->assertSame(0, FlightOrder::count());
    }

    public function test_pengajuan_menunggu_harga_tanpa_invoice_dan_tidak_bisa_dibayar(): void
    {
        $route = $this->ticketRoute(800000, 1500000, 'KUL');
        $u = $this->buyer();
        $pulang = now()->addDays(30)->toDateString();
        $order = $this->requestTicket($u, ['depart_date' => $pulang, 'round_trip' => true, 'return_date' => $pulang, 'pax_count' => 4, 'request_note' => 'Mohon jam pagi'], $route);

        $this->assertSame(FlightOrder::REQUESTED, $order->status);
        $this->assertSame(['Uji Air', 'KNO', 'KUL', 'pp', 4, 1500000, 0], [$order->airline, $order->origin_code, $order->destination_code, $order->trip_type, $order->pax_count, $order->estimated_unit_price, (int) $order->total_amount]);
        $this->assertSame($pulang, $order->return_date->toDateString(), 'pulang boleh di hari yang sama');
        $this->assertSame(0, Invoice::count());
        $this->assertFalse($order->canBePaid());

        $this->actingAs($u)->post('/bayar', ['payable_type' => 'flight', 'code' => $order->code, 'method' => 'va_bsi', 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame(0, Payment::count());

        $this->actingAs($u)->get(route('customer.flight-orders.show', $order))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('trip.request_note', 'Mohon jam pagi')->where('request.dp_percent', 30));
    }

    public function test_admin_menetapkan_harga_final_lalu_invoice_terbit_dan_bisa_dibayar(): void
    {
        $u = $this->buyer();
        $order = $this->requestTicket($u, ['pax_count' => 3, 'depart_date' => now()->addDays(90)->toDateString()], $this->ticketRoute(1000000));
        $admin = $this->ticketAdmin();

        // harga web Rp1.000.000, harga maskapai naik → admin menjual Rp1.200.000
        $order = $this->priceTicket($order, 1200000, ['ticket_info' => "OD361 29NOV KNOKUL 0810 1025", 'price_note' => 'Harga musim liburan'], $admin);

        $this->assertSame('menunggu_pembayaran', $order->status);
        $this->assertSame(3600000, (int) $order->total_amount);
        $this->assertSame($admin->id, $order->priced_by);
        $this->assertTrue($order->expires_at->isFuture());
        $this->assertSame(now()->addDays(60)->toDateString(), $order->settlement_due_at->toDateString(), 'lunas H-30');
        $this->assertFalse($order->requiresFullPayment());
        $this->assertSame(1080000, $order->minimumPayment(), 'DP 30%');
        $invoice = $order->activeInvoice();
        $this->assertSame(3600000, (int) $invoice->amount);
        $this->assertStringContainsString('OD361 29NOV KNOKUL', $invoice->items[0]['description']);
        $this->assertTrue($order->canBePaid());

        // tidak bisa ditetapkan dua kali
        $this->actingAs($admin)->post(route('admin.flight-orders.price', $order), ['unit_price' => 1, 'pax_count' => 1, 'depart_date' => now()->addDays(90)->toDateString()])
            ->assertSessionHasErrors();
        $this->actingAs($admin)->post(route('admin.flight-orders.price', $order), ['unit_price' => 1000, 'pax_count' => 1, 'depart_date' => now()->addDays(90)->toDateString()])
            ->assertSessionHasErrors('unit_price');
        $this->assertSame(1, $order->invoices()->count());
    }

    public function test_keberangkatan_kurang_dari_h30_wajib_lunas(): void
    {
        $order = $this->ticketOrder($this->buyer(), 2, 1000000, 10);

        $this->assertTrue($order->requiresFullPayment());
        $this->assertSame(2000000, $order->minimumPayment());
    }

    public function test_admin_menolak_pengajuan(): void
    {
        $order = $this->requestTicket($this->buyer(), [], $this->ticketRoute());
        $admin = $this->ticketAdmin();

        $this->actingAs($admin)->post(route('admin.flight-orders.reject', $order), ['reason' => 'Kursi tanggal itu sudah penuh'])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', $order->fresh()->status);
        $this->assertSame('Kursi tanggal itu sudah penuh', $order->fresh()->price_note);
        $this->actingAs($admin)->post(route('admin.flight-orders.reject', $order), ['reason' => 'Sekali lagi ya'])->assertStatus(422);
    }

    public function test_pengajuan_tanpa_harga_kedaluwarsa_saat_tanggal_berangkat_tiba(): void
    {
        $order = $this->requestTicket($this->buyer(), ['depart_date' => now()->addDays(8)->toDateString()], $this->ticketRoute());

        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame(FlightOrder::REQUESTED, $order->fresh()->status);

        $this->travel(8)->days();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('kedaluwarsa', $order->fresh()->status);
    }

    public function test_admin_kelola_rute_tanpa_kursi(): void
    {
        $admin = $this->ticketAdmin();
        $airline = \App\Models\Airline::create(['name' => 'Batik Air Malaysia']);

        $this->actingAs($admin)->post(route('admin.crud.store', 'rute-tiket'), [
            'airline_id' => $airline->id, 'origin_country' => 'Thailand', 'destination_code' => 'CGK', 'price_oneway' => 1150000, 'price_pp' => '', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $r = FlightRoute::sole();
        $this->assertSame(['Thailand', 'CGK', 1150000, null], [$r->origin_country, $r->destination_code, $r->price_oneway, $r->price_pp]);

        $this->actingAs($admin)->post(route('admin.crud.store', 'rute-tiket'), ['airline_id' => $airline->id, 'origin_country' => 'Atlantis', 'destination_code' => 'XXX', 'price_oneway' => 1])
            ->assertSessionHasErrors(['origin_country', 'destination_code']);
        $this->actingAs($admin)->get(route('admin.crud.index', 'rute-tiket'))->assertOk();
    }

    public function test_pesanan_lama_dari_jadwal_seat_tetap_bisa_dibuka(): void
    {
        $u = $this->buyer();
        $flight = Flight::create([
            'airline' => 'Saudia', 'flight_number' => 'SV 1', 'origin_code' => 'CGK', 'origin_city' => 'Jakarta', 'destination_code' => 'JED', 'destination_city' => 'Jeddah',
            'depart_at' => now()->addMonths(2), 'arrive_at' => now()->addMonths(2)->addHours(9), 'price' => 1000000, 'seats_available' => 8,
        ]);
        $order = FlightOrder::create([
            'code' => 'T-LAMA-1', 'user_id' => $u->id, 'flight_id' => $flight->id, 'pax_count' => 2, 'unit_price' => 1000000, 'total_amount' => 2000000,
            'status' => 'menunggu_pembayaran', 'expires_at' => now()->addDay(), 'settlement_due_at' => now()->addMonth(),
        ]);
        app(\App\Services\InvoiceService::class)->issueInvoice($order);

        $this->actingAs($u)->get(route('customer.flight-orders.show', $order))->assertOk()->assertInertia(fn (Assert $p) => $p->where('trip.legacy', true)->where('trip.airline', 'Saudia'));
        $this->actingAs($this->ticketAdmin())->get(route('admin.flight-orders.show', $order))->assertOk();
        $this->actingAs($this->ticketAdmin())->get(route('admin.flight-orders.index'))->assertOk();

        $order->cancelOrder('dibatalkan');
        $this->assertSame(10, $flight->fresh()->seats_available, 'seat pesanan lama tetap dikembalikan ke stok');
    }
}
