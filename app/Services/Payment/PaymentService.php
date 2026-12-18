<?php

namespace App\Services\Payment;

use App\Contracts\Payable;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\SystemNotification;
use App\Services\InvoiceService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur: buat order → generate transaksi (VA/QRIS) → pelanggan bayar → webhook → status otomatis diperbarui.
 */
class PaymentService
{
    public function __construct(private InvoiceService $invoices) {}

    public static function gateway(?string $name = null): PaymentGateway
    {
        return match ($name ?? config('payment.gateway')) {
            'xendit' => app(XenditGateway::class),
            default => app(SimulatorGateway::class),
        };
    }

    /**
     * Membuat transaksi pembayaran untuk sebuah pesanan.
     *
     * Idempotensi:
     *  - idempotency_key dari form (UUID per klik) → submit ganda mengembalikan transaksi yang sama.
     *  - hanya SATU transaksi aktif per pesanan; transaksi lama dengan nominal/metode sama dipakai ulang.
     */
    public function create(Model&Payable $payable, User $user, string $method, ?int $amount, ?string $idempotencyKey = null): Payment
    {
        if (! in_array($method, config('payment.methods'), true)) {
            throw ValidationException::withMessages(['method' => 'Metode pembayaran tidak tersedia.']);
        }

        // Kunci idempotensi dibatasi per pengguna: kunci yang sama dari pengguna lain tidak pernah mengembalikan transaksi orang lain
        $key = $idempotencyKey ? 'client:'.$user->id.':'.substr($idempotencyKey, 0, 60) : null;
        if ($key && ($existing = Payment::where('idempotency_key', $key)->where('user_id', $user->id)->first())) {
            return $existing;
        }

        return DB::transaction(function () use ($payable, $user, $method, $amount, $key) {
            // Kunci baris pesanan → cegah dua transaksi dibuat bersamaan
            $payable = $payable->newQuery()->lockForUpdate()->findOrFail($payable->getKey());

            if (! $payable->canBePaid()) {
                throw ValidationException::withMessages(['amount' => 'Pesanan ini tidak dapat dibayar saat ini.']);
            }

            // Kwitansi tunai yang menunggu verifikasi admin dianggap sudah menutup sebagian tagihan → cegah bayar dobel
            $pendingCash = (int) $payable->payments()->where('status', 'menunggu_verifikasi')->sum('amount');
            $outstanding = $payable->outstandingAmount() - $pendingCash;
            if ($outstanding <= 0) {
                throw ValidationException::withMessages(['amount' => 'Sisa tagihan sudah tertutup oleh pembayaran tunai yang sedang menunggu verifikasi admin.']);
            }
            $min = min($payable->minimumPayment(), $outstanding);
            $amount = $payable->allowsCustomAmount() ? (int) ($amount ?: $min) : $outstanding;

            if ($amount < $min || $amount > $outstanding) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal harus antara Rp'.number_format($min, 0, ',', '.').' dan Rp'.number_format($outstanding, 0, ',', '.').'.',
                ]);
            }

            $active = $payable->payments()->where('status', 'menunggu_pembayaran')->where('expires_at', '>', now())->get();
            foreach ($active as $p) {
                if ($p->method === $method && (int) $p->amount === $amount) {
                    return $p; // pakai ulang VA yang masih aktif
                }
            }
            // Nominal/metode berubah → nonaktifkan VA lama agar tidak terjadi pembayaran ganda
            foreach ($active as $p) {
                $this->cancel($p, 'Diganti transaksi baru');
            }

            $gateway = self::gateway();
            $payment = new Payment([
                'code' => 'PAY-'.now()->format('ymdHis').'-'.strtoupper(Str::random(5)),
                'user_id' => $user->id,
                'payable_type' => $payable->getMorphClass(),
                'payable_id' => $payable->getKey(),
                'amount' => $amount,
                'method' => $method,
                'gateway' => $gateway->name(),
                'status' => 'menunggu_pembayaran',
                'idempotency_key' => $key ?? 'auto:'.Str::uuid(),
                'expires_at' => $payable->paymentExpiry(),
            ]);
            if ($payable instanceof \App\Models\Booking) {
                $payment->payment_installment_id = $payable->installments()->where('status', '!=', 'lunas')->value('id');
            }

            $charge = $gateway->createCharge($payment, $user->name);
            $payment->fill([
                'gateway_id' => $charge->gatewayId,
                'va_number' => $charge->vaNumber,
                'qr_string' => $charge->qrString,
                'gateway_response' => $charge->raw,
            ])->save();

            Audit::log('pembayaran.dibuat', "Membuat transaksi {$payment->code} ({$payment->method_label}) Rp".number_format($amount, 0, ',', '.')." untuk {$payable->code}", $payment);

            $user->notify(new SystemNotification(
                'pembayaran', 'Instruksi Pembayaran '.$payable->code,
                "Silakan bayar Rp".number_format($amount, 0, ',', '.')." melalui {$payment->method_label}".
                ($payment->va_number ? " nomor VA {$payment->va_number}" : '').' sebelum '.$payment->expires_at->translatedFormat('d M Y H:i').' WIB.',
                route('payments.show', $payment), 'Lihat Instruksi'
            ));

            return $payment;
        });
    }

    public function cancel(Payment $payment, string $reason = 'Dibatalkan'): void
    {
        if ($payment->status !== 'menunggu_pembayaran') return;
        self::gateway($payment->gateway)->cancelCharge($payment);
        $payment->update(['status' => 'gagal', 'gateway_response' => array_merge($payment->gateway_response ?? [], ['cancel_reason' => $reason])]);
    }

    /**
     * Memproses webhook. Mengembalikan string hasil untuk dicatat.
     *
     * @throws InvalidSignatureException
     */
    public function handleWebhook(string $gatewayName, Request $request): string
    {
        $gateway = self::gateway($gatewayName);

        try {
            $data = $gateway->parseWebhook($request);
        } catch (InvalidSignatureException $e) {
            Log::warning("Webhook $gatewayName signature tidak valid", ['ip' => $request->ip()]);
            WebhookEvent::create([
                'gateway' => $gatewayName, 'event_id' => 'invalid_'.Str::uuid(), 'event_type' => 'invalid_signature',
                'signature_valid' => false, 'payload' => $request->all(), 'result' => 'ditolak',
            ]);
            throw $e;
        }

        if (! $data || $data->eventId === '') {
            return 'diabaikan';
        }

        // Idempotensi tingkat event: event_id unik.
        // Pencatatan event & pemrosesan pembayaran berada dalam SATU transaksi: bila pemrosesan gagal (error/DB putus),
        // catatan event ikut dibatalkan sehingga kiriman ulang dari gateway diproses lagi — bukan dianggap "duplikat"
        // dan pembayaran pelanggan hilang tanpa jejak.
        try {
            return DB::transaction(function () use ($gatewayName, $data) {
                $event = WebhookEvent::create([
                    'gateway' => $gatewayName, 'event_id' => $gatewayName.':'.$data->eventId, 'event_type' => $data->eventType,
                    'signature_valid' => true, 'payload' => $data->raw,
                ]);

                $result = $this->processWebhook($data, $gatewayName);
                $event->update(['result' => $result, 'processed_at' => now()]);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplikat'; // sudah pernah diproses
        }
    }

    /** Terapkan hasil webhook ke transaksi. Dipanggil di dalam transaksi DB. */
    private function processWebhook(WebhookData $data, string $gatewayName): string
    {
        $payment = Payment::where('code', $data->paymentCode)->lockForUpdate()->first();
        if (! $payment) return 'payment_tidak_ditemukan';
        if ($payment->status === 'dibayar') return 'sudah_dibayar'; // idempotensi tingkat transaksi
        // Webhook gateway A tidak boleh melunasi transaksi gateway B (mis. webhook simulator untuk VA Xendit / transaksi tunai)
        if ($payment->gateway !== $gatewayName) {
            Log::error('Webhook dari gateway lain', ['payment' => $payment->code, 'gateway_transaksi' => $payment->gateway, 'gateway_webhook' => $gatewayName]);

            return 'gateway_tidak_cocok';
        }

        if ($data->status === 'expired') {
            $payment->update(['status' => 'kedaluwarsa']);
            return 'kedaluwarsa';
        }
        if ($data->status === 'failed') {
            $payment->update(['status' => 'gagal']);
            \App\Support\AdminNotifier::notify('pembayaran', 'Pembayaran gagal '.$payment->code,
                ($payment->user?->name ?? 'Pelanggan').' — Rp'.number_format($payment->amount, 0, ',', '.').' via '.$payment->method_label.' ('.$payment->payable?->code.') ditolak oleh payment gateway.',
                route('admin.payments.index', ['q' => $payment->code]), true, 'danger');
            return 'gagal';
        }
        if ($data->status !== 'paid') return 'diabaikan';

        if ($data->amount !== (int) $payment->amount) {
            Log::error('Nominal webhook tidak cocok', ['payment' => $payment->code, 'webhook' => $data->amount]);
            // uang pelanggan sudah keluar tapi tidak tercatat → admin wajib tahu (bukan hanya di log)
            \App\Support\AdminNotifier::notify('pembayaran', 'PERIKSA: nominal pembayaran tidak cocok '.$payment->code,
                'Gateway melaporkan Rp'.number_format($data->amount, 0, ',', '.').' sedangkan tagihan transaksi Rp'.number_format((int) $payment->amount, 0, ',', '.')
                .'. Pembayaran TIDAK dicatat otomatis. Cocokkan di dashboard gateway lalu tindak lanjuti manual.',
                route('admin.payments.index', ['q' => $payment->code]), true, 'danger');
            return 'nominal_tidak_cocok';
        }

        $this->markPaid($payment);

        return 'dibayar';
    }

    /** Tandai lunas + terapkan ke pesanan + perbarui status invoice + notifikasi. Harus dipanggil di dalam transaksi DB. */
    public function markPaid(Payment $payment, ?\Carbon\CarbonInterface $paidAt = null): void
    {
        // Penjaga terakhir anti dobel: status dibaca ulang dari database DENGAN kunci baris. Tanpa ini, dua jalur yang
        // berjalan bersamaan (webhook + tombol "Cek gateway" admin) sama-sama menambah paid_amount pesanan.
        if (Payment::whereKey($payment->getKey())->lockForUpdate()->value('status') === 'dibayar') {
            return;
        }
        $payment->update(['status' => 'dibayar', 'paid_at' => $paidAt ?? now()]);

        /** @var Model&Payable $payable */
        $payable = $payment->payable()->lockForUpdate()->first();

        // Hanya bagian yang menutup sisa tagihan yang dihitung ke pesanan. Sisanya (pembayaran ganda setelah lunas,
        // kelebihan dari sisa tagihan, atau uang masuk untuk pesanan yang sudah batal/kedaluwarsa) TIDAK diterapkan
        // — kalau diterapkan, pesanan batal "hidup lagi" dan kursi terhitung dobel — melainkan otomatis diajukan refund.
        $open = $payable->acceptsPayment();
        $apply = $open ? min($payable->outstandingAmount(), (int) $payment->amount) : 0;
        $excess = (int) $payment->amount - $apply;

        if ($excess > 0) {
            $this->recordExcess($payment, $payable, $excess, $apply === 0
                ? ($open ? "Pembayaran ganda terdeteksi otomatis ({$payment->code}): tagihan sudah lunas." : "Pembayaran {$payment->code} masuk setelah pesanan berstatus {$payable->status}.")
                : "Kelebihan pembayaran {$payment->code} dari sisa tagihan.");
        }
        if ($apply <= 0) {
            return;
        }

        $payable->applyPayment($payment, $apply);
        $this->invoices->syncPaidStatus($payable);

        Audit::log('pembayaran.diterima', "Pembayaran {$payment->code} Rp".number_format($payment->amount, 0, ',', '.')." diterima untuk {$payable->code}", $payment, [], ['status' => 'dibayar'], null);

        $remaining = $payable->outstandingAmount();
        $payment->user->notify(new SystemNotification(
            'pembayaran', 'Pembayaran Diterima — '.$payable->code,
            // VA/QRIS sudah terverifikasi otomatis oleh gateway → pelanggan tidak perlu mengunggah bukti
            'Terima kasih, pembayaran Rp'.number_format($payment->amount, 0, ',', '.').' via '.$payment->method_label.' telah kami terima dan tercatat di invoice.'.
            ($remaining > 0 ? ' Sisa tagihan: Rp'.number_format($remaining, 0, ',', '.').'.' : ' Tagihan Anda telah LUNAS.'),
            $payable->customerUrl(), 'Lihat Pesanan'
        ));

        $rp = 'Rp'.number_format($payment->amount, 0, ',', '.');
        if ($remaining <= 0) {
            // Lunas → admin harus segera menindaklanjuti (email + lonceng), langsung ke halaman pesanan
            \App\Support\AdminNotifier::notify('pembayaran', 'LUNAS — '.$payable->code.' siap diproses',
                "{$payment->user->name} melunasi tagihan ({$rp} via {$payment->method_label}, total Rp".number_format((int) $payable->total_amount, 0, ',', '.').'). '.$this->nextAdminStep($payable),
                $this->adminUrl($payable), true, 'success');

            return;
        }
        \App\Support\AdminNotifier::notify('pembayaran', 'Pembayaran masuk '.$payable->code,
            "{$rp} via {$payment->method_label} · sisa tagihan Rp".number_format($remaining, 0, ',', '.'), route('admin.payments.index', ['q' => $payment->code]), true, 'success');
    }

    /** Tindakan admin setelah pesanan lunas */
    private function nextAdminStep(Model $payable): string
    {
        return match (true) {
            $payable instanceof \App\Models\Booking => 'Langkah berikutnya: periksa dokumen jamaah dan kirim info keberangkatan.',
            $payable instanceof \App\Models\FlightOrder => 'Langkah berikutnya: periksa manifest penumpang lalu terbitkan e-ticket.',
            $payable instanceof \App\Models\VisaApplication => 'Langkah berikutnya: tunggu berkas visa dari pelanggan lalu verifikasi.',
            default => 'Segera tindak lanjuti pesanan ini.',
        };
    }

    private function adminUrl(Model $payable): string
    {
        return match (true) {
            $payable instanceof \App\Models\Booking => route('admin.bookings.show', $payable),
            $payable instanceof \App\Models\FlightOrder => route('admin.flight-orders.show', $payable),
            $payable instanceof \App\Models\VisaApplication => route('admin.visa.show', $payable),
            default => route('admin.payments.index'),
        };
    }

    /**
     * Dana yang masuk tetapi tidak dihitung ke pesanan → refund otomatis (diajukan, ditinjau admin).
     * Ditandai excess_payment agar persetujuannya tidak mengurangi total dibayar pesanan.
     */
    private function recordExcess(Payment $payment, Model&Payable $payable, int $amount, string $reason): void
    {
        $refund = Refund::create([
            'code' => 'RF-'.now()->format('ymd').'-'.strtoupper(Str::random(4)),
            'type' => 'refund', 'excess_payment' => true,
            'user_id' => $payment->user_id,
            'refundable_type' => $payable->getMorphClass(), 'refundable_id' => $payable->getKey(),
            'requested_amount' => $amount,
            'reason' => $reason,
            'bank_name' => '-', 'account_number' => '-', 'account_holder' => '-',
        ]);
        $rp = 'Rp'.number_format($amount, 0, ',', '.');
        Audit::log('pembayaran.kelebihan', "Dana {$rp} dari {$payment->code} tidak dihitung ke {$payable->code}, refund {$refund->code} diajukan otomatis. {$reason}", $payment, [], [], null);

        \App\Support\AdminNotifier::notify('refund', 'Kelebihan dana '.$payable->code,
            "{$rp} dari {$payment->code} perlu dikembalikan ({$refund->code}). {$reason}",
            route('admin.refunds.index', ['q' => $refund->code]), true, 'danger');
        $payment->user?->notify(new SystemNotification('refund', 'Kelebihan Pembayaran — '.$payable->code,
            "Kami menerima {$rp} yang melebihi tagihan pesanan {$payable->code}. Dana ini akan dikembalikan; admin akan menghubungi Anda untuk data rekening.",
            route('customer.refunds.index'), 'Lihat Refund', true, false, 'warning'));
    }

    /** Cron: tandai transaksi yang lewat batas waktu sebagai kedaluwarsa */
    public function expireStale(): int
    {
        return Payment::where('status', 'menunggu_pembayaran')->where('expires_at', '<', now())
            ->update(['status' => 'kedaluwarsa', 'updated_at' => now()]);
    }
}
