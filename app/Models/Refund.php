<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    /** Jenis pengajuan: batalkan seluruh pesanan, kurangi sebagian jamaah, atau pengembalian dana saja */
    public const TYPES = ['pembatalan' => 'Pembatalan pesanan', 'pengurangan' => 'Pengurangan jamaah', 'perubahan' => 'Perubahan jamaah', 'refund' => 'Pengembalian dana'];

    protected $fillable = [
        'code', 'type', 'passenger_ids', 'excess_payment', 'user_id', 'refundable_type', 'refundable_id', 'requested_amount', 'approved_amount', 'reason',
        'bank_name', 'account_number', 'account_holder', 'proof_path', 'status', 'admin_note', 'transfer_proof_path',
        'reviewed_by', 'reviewed_at',
    ];

    protected $hidden = ['account_number'];

    protected $attributes = ['status' => 'diajukan'];

    protected function casts(): array
    {
        return [
            'account_number' => \App\Casts\SafeEncrypted::class, 'reviewed_at' => 'datetime',
            'requested_amount' => 'integer', 'approved_amount' => 'integer', 'passenger_ids' => 'array', 'excess_payment' => 'boolean',
        ];
    }

    public function refundable() { return $this->morphTo(); }

    /**
     * Dana pesanan yang masih bisa dikembalikan. Setiap refund yang disetujui langsung mengurangi total dibayar
     * pesanan atau menutup pesanannya (dibatalkan / refund), jadi dana yang sama tidak bisa dikembalikan dua kali.
     */
    public static function availableFor(?Model $order): int
    {
        if (! $order || ! method_exists($order, 'acceptsPayment') || ! $order->acceptsPayment()) return 0;

        return max(0, (int) $order->paid_amount);
    }

    /**
     * Nominal yang dikembalikan bila pengajuan ini disetujui — ditetapkan sistem, tidak diketik admin:
     * kelebihan dana = sebesar kelebihannya; pembatalan = seluruh dana yang sudah dibayar;
     * lainnya = sesuai pengajuan, maksimal dana yang sudah dibayar.
     */
    public function payoutAmount(): int
    {
        if ($this->excess_payment) return (int) $this->requested_amount;
        $available = self::availableFor($this->refundable);

        return $this->type === 'pembatalan' ? $available : min((int) $this->requested_amount, $available);
    }

    /** Halaman detail pesanan di panel admin (umrah / tiket / visa) */
    public function adminOrderUrl(): ?string
    {
        return match (true) {
            $this->refundable instanceof Booking => route('admin.bookings.show', $this->refundable),
            $this->refundable instanceof FlightOrder => route('admin.flight-orders.show', $this->refundable),
            $this->refundable instanceof VisaApplication => route('admin.visa.show', $this->refundable),
            default => null,
        };
    }
    public function user() { return $this->belongsTo(User::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
