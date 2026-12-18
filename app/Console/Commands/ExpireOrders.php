<?php

namespace App\Console\Commands;

use App\Models\FlightOrder;
use App\Notifications\SystemNotification;
use App\Services\BookingService;
use App\Services\Payment\PaymentService;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Auto-expire: transaksi VA/QRIS, hold kursi umrah, dan order tiket yang lewat batas bayar */
class ExpireOrders extends Command
{
    protected $signature = 'orders:expire';
    protected $description = 'Kedaluwarsakan pembayaran & pesanan yang melewati batas waktu, lepas kursi yang ditahan';

    public function handle(PaymentService $payments, BookingService $bookings): int
    {
        $p = $payments->expireStale();
        $b = $bookings->releaseExpiredHolds();

        $f = 0;
        FlightOrder::where('status', 'menunggu_pembayaran')->where('expires_at', '<', now())->lazyById()->each(function (FlightOrder $o) use (&$f) {
            // Diperiksa ulang di bawah kunci baris: DP yang masuk tepat saat cron berjalan tidak boleh ikut dikedaluwarsakan
            $expired = DB::transaction(function () use ($o) {
                $fresh = FlightOrder::lockForUpdate()->find($o->id);
                if (! $fresh || $fresh->status !== 'menunggu_pembayaran' || ! $fresh->expires_at?->isPast()) return false;

                return $fresh->cancelOrder('kedaluwarsa');
            });
            if (! $expired) return;
            Audit::log('pesanan.kedaluwarsa', "Order tiket {$o->code} kedaluwarsa, kursi dikembalikan", $o, [], [], null);
            $o->user->notify(new SystemNotification('pesanan', 'Pesanan Tiket Kedaluwarsa — '.$o->code,
                'Batas waktu pembayaran telah lewat. Silakan ajukan ulang.', route('flights.index'), 'Ajukan Lagi', true, false, 'warning'));
            $f++;
        });

        // Pengajuan tiket yang belum diberi harga sampai hari keberangkatan → ditutup (tidak ada dana masuk)
        FlightOrder::where('status', FlightOrder::REQUESTED)->whereDate('depart_date', '<=', today())->lazyById()->each(function (FlightOrder $o) use (&$f) {
            if (! $o->cancelOrder('kedaluwarsa')) return;
            Audit::log('pesanan.kedaluwarsa', "Pengajuan tiket {$o->code} kedaluwarsa (belum diberi harga sampai tanggal berangkat)", $o, [], [], null);
            $o->user->notify(new SystemNotification('pesanan', 'Pengajuan Tiket Kedaluwarsa — '.$o->code,
                'Tanggal keberangkatan pada pengajuan Anda sudah tiba sebelum harga dapat ditetapkan. Silakan ajukan kembali dengan tanggal lain.',
                route('flights.index'), 'Ajukan Lagi', true, false, 'warning'));
            $f++;
        });
        $this->info("Pembayaran kedaluwarsa: $p | Booking dilepas: $b | Tiket kedaluwarsa: $f");

        return self::SUCCESS;
    }
}
