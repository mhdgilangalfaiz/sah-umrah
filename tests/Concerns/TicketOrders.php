<?php

namespace Tests\Concerns;

use App\Models\Airline;
use App\Models\FlightOrder;
use App\Models\FlightRoute;
use App\Models\User;

/**
 * Alur tiket (18/12/2026): pelanggan mengajukan → admin menetapkan harga → invoice terbit → bayar → manifest → e-ticket.
 * Helper untuk membuat pesanan tiket lewat endpoint sungguhan.
 */
trait TicketOrders
{
    protected function ticketRoute(int $oneway = 1000000, ?int $pp = null, string $destination = 'JED', string $country = 'Indonesia', string $airline = 'Uji Air'): FlightRoute
    {
        return FlightRoute::create([
            'airline_id' => Airline::firstOrCreate(['name' => $airline])->id, 'origin_country' => $country,
            'destination_code' => $destination, 'price_oneway' => $oneway, 'price_pp' => $pp, 'is_active' => true,
        ]);
    }

    protected function ticketAdmin(): User
    {
        $a = User::factory()->create();
        $a->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $a;
    }

    /** Pelanggan mengirim pengajuan (status menunggu_harga) */
    protected function requestTicket(User $buyer, array $data = [], ?FlightRoute $route = null): FlightOrder
    {
        $route ??= FlightRoute::first() ?? $this->ticketRoute();
        $this->actingAs($buyer)->post(route('checkout.flight.store'), array_merge([
            'flight_route_id' => $route->id, 'origin_code' => 'KNO', 'depart_date' => now()->addDays(60)->toDateString(),
            'pax_count' => 1, 'buyer_type' => 'perorangan', 'bill_name' => 'Jaya', 'contact_email' => 'jaya@gmail.com',
            'contact_phone' => '0812', 'agree' => true,
        ], $data))->assertSessionHasNoErrors();

        return FlightOrder::latest('id')->first();
    }

    /** Admin menetapkan harga final → invoice terbit, status menunggu_pembayaran */
    protected function priceTicket(FlightOrder $order, int $unitPrice, array $data = [], ?User $admin = null): FlightOrder
    {
        $this->actingAs($admin ?? $this->ticketAdmin())->post(route('admin.flight-orders.price', $order), array_merge([
            'unit_price' => $unitPrice, 'pax_count' => $order->pax_count, 'depart_date' => $order->depart_date->toDateString(),
        ], $data))->assertSessionHasNoErrors();

        return $order->fresh();
    }

    /** Pengajuan + harga sekaligus: pesanan siap dibayar */
    protected function ticketOrder(User $buyer, int $pax = 1, int $unitPrice = 1000000, int $daysAhead = 60, array $data = []): FlightOrder
    {
        $order = $this->requestTicket($buyer, array_merge(['pax_count' => $pax, 'depart_date' => now()->addDays($daysAhead)->toDateString()], $data));

        return $this->priceTicket($order, $unitPrice);
    }
}
