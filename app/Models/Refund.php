<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    /** Jenis pengajuan: batalkan seluruh pesanan, kurangi sebagian jamaah, atau pengembalian dana saja */
    public const TYPES = ['pembatalan' => 'Pembatalan pesanan', 'pengurangan' => 'Pengurangan jamaah', 'perubahan' => 'Perubahan jamaah', 'refund' => 'Pengembalian dana'];

    protected $fillable = [
        'code', 'type', 'passenger_ids', 'user_id', 'refundable_type', 'refundable_id', 'requested_amount', 'approved_amount', 'reason',
        'bank_name', 'account_number', 'account_holder', 'proof_path', 'status', 'admin_note', 'transfer_proof_path',
        'reviewed_by', 'reviewed_at',
    ];

    protected $hidden = ['account_number'];

    protected $attributes = ['status' => 'diajukan'];

    protected function casts(): array
    {
        return [
            'account_number' => \App\Casts\SafeEncrypted::class, 'reviewed_at' => 'datetime',
            'requested_amount' => 'integer', 'approved_amount' => 'integer', 'passenger_ids' => 'array',
        ];
    }

    public function refundable() { return $this->morphTo(); }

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
