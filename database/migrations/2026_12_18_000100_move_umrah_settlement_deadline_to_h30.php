<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Batas pelunasan paket umrah diubah dari H-40 menjadi H-30 keberangkatan.
 * Pesanan cicilan yang masih berjalan ikut disesuaikan: batas pelunasan & jatuh tempo termin "Pelunasan" yang belum lunas
 * digeser ke H-30. Termin yang sempat ditandai "terlambat" padahal batas barunya belum lewat dikembalikan statusnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->shiftTo(30);
    }

    public function down(): void
    {
        $this->shiftTo(40);
    }

    private function shiftTo(int $days): void
    {
        $bookings = DB::table('bookings')
            ->join('package_departures', 'package_departures.id', '=', 'bookings.package_departure_id')
            ->where('bookings.payment_scheme', 'cicilan')
            ->whereIn('bookings.status', ['menunggu_pembayaran', 'cicilan_berjalan'])
            ->get(['bookings.id', 'bookings.payment_deadline', 'package_departures.departure_date']);

        foreach ($bookings as $b) {
            $old = $b->payment_deadline;
            $deadline = Carbon::parse($b->departure_date)->subDays($days)->toDateString();
            DB::table('bookings')->where('id', $b->id)->update(['payment_deadline' => $deadline]);

            if (! $old) continue;
            $installments = DB::table('payment_installments')->where('booking_id', $b->id)
                ->where('status', '!=', 'lunas')->whereDate('due_date', $old)->get(['id', 'amount', 'paid_amount', 'status']);

            foreach ($installments as $i) {
                $status = $i->status;
                if ($status === 'terlambat' && $deadline >= today()->toDateString()) {
                    $status = (int) $i->paid_amount > 0 ? 'sebagian' : 'belum_dibayar';
                }
                DB::table('payment_installments')->where('id', $i->id)->update(['due_date' => $deadline, 'status' => $status]);
            }
        }
    }
};
