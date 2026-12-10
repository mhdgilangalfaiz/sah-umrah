<?php

namespace App\Models\Concerns;

use App\Models\BookingPassenger;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;

trait IsPayable
{
    public function user() { return $this->belongsTo(User::class); }
    public function payments() { return $this->morphMany(Payment::class, 'payable')->latest(); }
    public function passengers() { return $this->morphMany(BookingPassenger::class, 'orderable'); }
    public function invoices() { return $this->morphMany(Invoice::class, 'invoiceable')->latest('issued_at'); }
    public function refunds() { return $this->morphMany(Refund::class, 'refundable'); }
    public function documents() { return $this->morphMany(Document::class, 'documentable'); }

    public function outstandingAmount(): int
    {
        return max(0, (int) $this->total_amount - (int) $this->paid_amount);
    }

    public function pendingPayment(): ?Payment
    {
        return $this->payments()->where('status', 'menunggu_pembayaran')->where('expires_at', '>', now())->first();
    }

    /** Nonaktifkan VA/QRIS yang masih menunggu agar pesanan yang ditutup tidak bisa dibayar lagi */
    public function cancelPendingPayments(string $reason): void
    {
        $service = app(\App\Services\Payment\PaymentService::class);
        foreach ($this->payments()->where('status', 'menunggu_pembayaran')->get() as $p) {
            $service->cancel($p, $reason);
        }
    }

    /**
     * Keterangan akhir pesanan yang sudah dibatalkan / di-refund / kedaluwarsa, untuk pelanggan.
     * null bila pesanan masih berjalan.
     *
     * @return array{state:string, label:string, title:string, message:string, refund:?array}|null
     */
    public function closureInfo(): ?array
    {
        if (! in_array($this->status, ['dibatalkan', 'refund', 'kedaluwarsa'], true)) return null;

        if ($this->status === 'kedaluwarsa') {
            return ['state' => 'kedaluwarsa', 'label' => 'Kedaluwarsa', 'title' => 'Pesanan Kedaluwarsa', 'refund' => null,
                'message' => 'Batas waktu pembayaran pesanan ini sudah terlewati sehingga pesanan dibatalkan otomatis oleh sistem. Silakan buat pesanan baru bila masih ingin melanjutkan.'];
        }

        $r = $this->refunds()->where('excess_payment', false)->whereIn('status', ['disetujui', 'selesai'])->latest('id')->first();
        $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
        $refund = $r && $r->approved_amount > 0 ? [
            'code' => $r->code, 'amount' => (int) $r->approved_amount, 'status' => $r->status,
            'bank' => trim(($r->bank_name ?? '').' '.($r->account_number ? '••••'.substr((string) $r->account_number, -4) : '')),
            'holder' => $r->account_holder, 'approved_at' => $r->reviewed_at?->format('d/m/Y'),
            'transferred_at' => $r->status === 'selesai' ? $r->updated_at->format('d/m/Y') : null,
            'admin_note' => $r->admin_note,
        ] : null;

        if ($refund && $refund['status'] === 'selesai') {
            return ['state' => 'dana_kembali', 'label' => 'Dibatalkan · Dana dikembalikan', 'title' => 'Pesanan Dibatalkan — Dana Telah Dikembalikan', 'refund' => $refund,
                'message' => "Pesanan ini telah dibatalkan atas pengajuan {$refund['code']}. Dana sebesar {$rp($refund['amount'])} telah ditransfer ke rekening Anda"
                    .($refund['bank'] ? " ({$refund['bank']}".($refund['holder'] ? " a.n. {$refund['holder']}" : '').')' : '')." pada {$refund['transferred_at']}. Pesanan ini sudah selesai dan tidak dapat diproses lagi."];
        }
        if ($refund) {
            return ['state' => 'refund_diproses', 'label' => 'Dibatalkan · Refund diproses', 'title' => 'Pesanan Dibatalkan — Pengembalian Dana Sedang Diproses', 'refund' => $refund,
                'message' => "Pengajuan {$refund['code']} telah disetujui pada {$refund['approved_at']} dan pesanan ini resmi dibatalkan. Dana sebesar {$rp($refund['amount'])} sedang diproses untuk ditransfer ke rekening Anda"
                    .($refund['bank'] ? " ({$refund['bank']})" : '').'. Anda akan menerima notifikasi beserta bukti transfer setelah dana dikirim.'];
        }

        return ['state' => 'dibatalkan', 'label' => 'Dibatalkan', 'title' => 'Pesanan Dibatalkan', 'refund' => null,
            'message' => 'Pesanan ini telah dibatalkan'.($this->getAttribute('cancel_reason') ? ' ('.$this->getAttribute('cancel_reason').')' : '').' dan tidak dapat diproses lagi. Hubungi admin melalui Pusat Bantuan bila ada pertanyaan.'];
    }

    /** Membuat kode pesanan unik, mis. SAH-U-261119-4F7K */
    public static function generateCode(string $prefix): string
    {
        do {
            $code = 'SAH-'.$prefix.'-'.now()->format('ymd').'-'.strtoupper(\Illuminate\Support\Str::random(4));
        } while (static::where('code', $code)->exists());

        return $code;
    }
}
