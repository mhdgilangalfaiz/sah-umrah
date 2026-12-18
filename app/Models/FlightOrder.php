<?php

namespace App\Models;

use App\Contracts\Payable;
use App\Models\Concerns\IsPayable;
use App\Notifications\SystemNotification;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class FlightOrder extends Model implements Payable
{
    use IsPayable;

    protected $fillable = [
        'code', 'user_id', 'flight_id', 'pax_count', 'unit_price', 'total_amount', 'paid_amount', 'status',
        'contact_email', 'contact_phone', 'pnr', 'issued_at', 'expires_at',
        'buyer_type', 'bill_company', 'bill_name', 'bill_address', 'settlement_due_at', 'manifest_uploaded_at', 'manifest_warnings',
        'manifest_accepted_at', 'manifest_accepted_by', 'manifest_revision_note',
        'flight_route_id', 'airline', 'origin_code', 'destination_code', 'trip_type', 'depart_date', 'return_date', 'request_note',
        'estimated_unit_price', 'ticket_info', 'price_note', 'priced_at', 'priced_by',
    ];

    /** Pengajuan tiket menunggu admin menetapkan harga final (belum ada invoice, belum bisa dibayar) */
    public const REQUESTED = 'menunggu_harga';

    /** Keberangkatan paling cepat H+7 dari tanggal pengajuan */
    public const MIN_LEAD_DAYS = 7;

    public const BUYER_TYPES = ['agen' => 'Agen / Travel', 'perorangan' => 'Perorangan / Keluarga'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime', 'expires_at' => 'datetime', 'settlement_due_at' => 'datetime', 'manifest_uploaded_at' => 'datetime', 'manifest_accepted_at' => 'datetime',
            'manifest_warnings' => 'array',
            'depart_date' => 'date:Y-m-d', 'return_date' => 'date:Y-m-d', 'priced_at' => 'datetime', 'estimated_unit_price' => 'integer',
            'unit_price' => 'integer', 'total_amount' => 'integer', 'paid_amount' => 'integer', 'pax_count' => 'integer',
        ];
    }

    public function flight() { return $this->belongsTo(Flight::class); }

    public function flightRoute() { return $this->belongsTo(FlightRoute::class); }

    /** Batas pengajuan "menunggu harga" yang boleh terbuka bersamaan per akun */
    public const MAX_OPEN_REQUESTS = 5;

    /** Pelanggan boleh membatalkan sendiri selama belum ada dana masuk (pengajuan / invoice belum dibayar) */
    public function cancellableByCustomer(): bool
    {
        return $this->isRequest() || ($this->status === 'menunggu_pembayaran' && (int) $this->paid_amount === 0);
    }

    public function isRequest(): bool { return $this->status === self::REQUESTED; }

    /** Tanggal berangkat: pengajuan (alur baru) atau jadwal seat (pesanan lama) */
    public function departAt(): ?CarbonInterface
    {
        return $this->depart_date ?? $this->flight?->depart_at;
    }

    public function returnAt(): ?CarbonInterface
    {
        return $this->flight_id ? $this->flight?->return_depart_at : $this->return_date;
    }

    public function airlineName(): ?string
    {
        return $this->airline ?? $this->flight?->airline;
    }

    /** "KNO → KUL (PP)" */
    public function routeLabel(): string
    {
        if (! $this->origin_code && $this->flight) return $this->flight->route_label;

        return $this->origin_code.' → '.$this->destination_code.($this->trip_type === 'pp' ? ' (PP)' : '');
    }

    /** Ringkasan perjalanan untuk halaman (pelanggan & admin), sama untuk pesanan lama maupun pengajuan */
    public function tripSummary(): array
    {
        $legacy = ! $this->origin_code && $this->flight;

        return [
            'legacy' => (bool) $legacy,
            'airline' => $this->airlineName(),
            'logo' => \App\Models\Airline::logoFor($this->airlineName()),
            'origin_code' => $legacy ? $this->flight->origin_code : $this->origin_code,
            'origin_city' => \App\Support\Airports::city($legacy ? $this->flight->origin_code : $this->origin_code),
            'destination_code' => $legacy ? $this->flight->destination_code : $this->destination_code,
            'destination_city' => \App\Support\Airports::city($legacy ? $this->flight->destination_code : $this->destination_code),
            'round_trip' => $legacy ? $this->flight->trip_type === 'pp' : $this->trip_type === 'pp',
            'depart' => $this->departAt()?->format('Y-m-d'),
            'return' => $this->returnAt()?->format('Y-m-d'),
            'route' => $this->routeLabel(),
            'request_note' => $this->request_note,
            'estimated_unit_price' => $this->estimated_unit_price,
            'price_note' => $this->price_note,
            'priced_at' => $this->priced_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * Batas pelunasan H-30 (config payment.flight_settlement_days) dari tanggal berangkat.
     * Bila jatuh sebelum/bersamaan dengan batas bayar pertama → = batas bayar pertama (wajib lunas, tanpa cicilan).
     */
    public static function settlementDueFor(CarbonInterface $departAt, CarbonInterface $hold): CarbonInterface
    {
        $due = $departAt->copy()->startOfDay()->subDays((int) config('payment.flight_settlement_days', 30))->endOfDay();

        return $due->lte($hold) ? $hold->copy() : $due;
    }

    /**
     * Keberangkatan sudah melewati batas pelunasan (H-30) saat dipesan → batas pelunasan = batas bayar DP,
     * jadi pembayaran pertama wajib lunas (tidak ada cicilan).
     */
    public function requiresFullPayment(): bool
    {
        return $this->settlement_due_at && $this->expires_at && $this->settlement_due_at->lte($this->expires_at);
    }

    /** DP minimum pembayaran pertama: persentase dari total (config payment.flight_min_dp_percent), dibulatkan ke atas per Rp1.000 */
    public function requiredDeposit(): int
    {
        if ($this->requiresFullPayment()) return (int) $this->total_amount;
        $pct = max(0, min(100, (int) config('payment.flight_min_dp_percent', 30)));

        return min((int) $this->total_amount, (int) (ceil($this->total_amount * $pct / 100 / 1000) * 1000));
    }

    /** Pembayaran pertama minimal DP, selanjutnya bebas dicicil (minimal nominal cicilan) sampai lunas */
    public function minimumPayment(): int
    {
        $outstanding = $this->outstandingAmount();
        if ((int) $this->paid_amount === 0) return min(max(1, $this->requiredDeposit()), $outstanding);

        return min((int) config('payment.min_installment_amount', 500000), $outstanding);
    }

    public function allowsCustomAmount(): bool { return true; }

    public function canBePaid(): bool
    {
        if ($this->status === 'menunggu_pembayaran') {
            return (bool) $this->expires_at?->isFuture();
        }
        if ($this->status === 'cicilan_berjalan') {
            return $this->outstandingAmount() > 0;
        }

        // Invoice direvisi naik setelah lunas (mis. tambah seat) → sisa tagihan tetap bisa dibayar tanpa mengubah status pesanan
        return in_array($this->status, ['dibayar', 'tiket_terbit'], true) && $this->outstandingAmount() > 0;
    }

    public function paymentExpiry(): CarbonInterface
    {
        // Sebelum DP masuk, VA tidak boleh melewati batas tahan seat
        if ($this->status === 'menunggu_pembayaran' && $this->expires_at) return $this->expires_at;

        return now()->addHours((int) config('payment.expiry_hours', 24));
    }

    /**
     * Terlambat: DP sudah masuk (seat terkunci) tetapi batas pelunasan H-30 sudah lewat dan tagihan belum lunas.
     * Pesanan tidak dibatalkan otomatis — hanya ditandai, pembeli diingatkan setiap hari, admin yang memutuskan.
     */
    public function isOverdue(): bool
    {
        return $this->outstandingAmount() > 0 && $this->settlement_due_at && $this->settlement_due_at->isPast()
            && ! in_array($this->status, [...self::CLOSED, 'menunggu_pembayaran'], true);
    }

    /** Kueri padanan isOverdue() untuk filter & hitungan admin */
    public function scopeOverdue($q)
    {
        return $q->whereNotIn('status', [...self::CLOSED, 'menunggu_pembayaran'])
            ->where('settlement_due_at', '<', now())->whereColumn('paid_amount', '<', 'total_amount');
    }

    /** Status pesanan yang sudah ditutup — seat sudah dikembalikan ke stok, tidak menerima dana lagi */
    public const CLOSED = ['dibatalkan', 'refund', 'kedaluwarsa'];

    public function acceptsPayment(): bool
    {
        return ! in_array($this->status, self::CLOSED, true);
    }

    public function applyPayment(Payment $payment, ?int $amount = null): void
    {
        $this->paid_amount = (int) $this->paid_amount + ($amount ?? (int) $payment->amount);
        // Pelunasan sisa tagihan revisi tidak boleh menurunkan status "tiket_terbit"
        if (in_array($this->status, ['menunggu_pembayaran', 'cicilan_berjalan'], true) && $this->outstandingAmount() <= 0) {
            $this->status = 'dibayar';
            // Lunas → pembeli diminta mengunggah manifest penumpang
            if (! $this->manifest_uploaded_at) {
                $order = $this;
                DB::afterCommit(fn () => $order->user?->notify(new SystemNotification('pesanan',
                    'Lunas — Silakan Unggah Manifest '.$order->code,
                    'Pembayaran '.$order->pax_count.' seat sudah lunas. Silakan unggah manifest penumpang (Excel) agar tiket dapat kami terbitkan.',
                    $order->customerUrl(), 'Unggah Manifest')));
            }
        } elseif ($this->status === 'menunggu_pembayaran') {
            // DP masuk → seat terkunci untuk pembeli, sisa tagihan dicicil sampai lunas
            $this->status = 'cicilan_berjalan';
        }
        $this->save();
    }

    /**
     * Tutup pesanan ($status: dibatalkan | refund | kedaluwarsa): seat dikembalikan ke stok penerbangan
     * (kecuali e-ticket sudah terbit — seat sudah terpakai di maskapai), VA aktif dinonaktifkan,
     * invoice yang belum lunas dibatalkan. Mengembalikan false bila pesanan ternyata sudah ditutup.
     */
    public function cancelOrder(string $status): bool
    {
        return DB::transaction(function () use ($status) {
            $order = self::lockForUpdate()->findOrFail($this->id);
            if (! $order->acceptsPayment()) return false;

            if ($order->flight_id && $order->status !== 'tiket_terbit') {
                Flight::whereKey($order->flight_id)->lockForUpdate()->first()?->increment('seats_available', $order->pax_count);
            }
            $order->update(['status' => $status]);
            $order->invoices()->where('type', 'invoice')->where('status', 'belum_lunas')->update(['status' => 'batal']);
            $order->cancelPendingPayments('Pesanan tiket ditutup');
            $this->setRawAttributes($order->getAttributes(), true);

            return true;
        });
    }

    /** Invoice tagihan yang sedang berlaku (revisi terbaru) */
    public function activeInvoice(): ?Invoice
    {
        return $this->invoices()->where('type', 'invoice')->active()->first();
    }

    /**
     * Detail penerbangan yang berlaku untuk pesanan ini: hasil revisi invoice bila admin mengubahnya,
     * selain itu diambil dari jadwal penerbangan. Jadwal penerbangan (stok mitra) tidak diubah karena dipakai pesanan lain.
     */
    public function flightDetails(): array
    {
        $override = $this->activeInvoice()?->details['flight'] ?? null;
        if ($override) return $override;

        $f = $this->flight;
        if (! $f) {
            return [
                'airline' => $this->airline,
                'flight_number' => null,
                'route' => $this->routeLabel(),
                'depart' => $this->depart_date?->translatedFormat('d M Y'),
                'return' => $this->return_date?->translatedFormat('d M Y'),
                'pnr' => $this->pnr,
            ];
        }
        $fmt = fn ($d) => $d?->translatedFormat('d M Y H:i');

        return [
            'airline' => $f->airline,
            'flight_number' => $f->flight_number,
            'route' => $f->route_label,
            'depart' => $fmt($f->depart_at),
            'return' => $fmt($f->return_depart_at),
            'pnr' => $this->pnr,
        ];
    }

    /** Keterangan baris tiket di invoice: jadwal per segmen + PNR, mis. "OD361 29NOV KNOKUL 0810 1025\nPNR : ABC123 / 30 PAX" */
    public function ticketDescription(): string
    {
        if (! $this->flight_id) {
            // pengajuan: jadwal/no. flight yang diisi admin saat menetapkan harga, selain itu rute + tanggal
            $lines = trim((string) $this->ticket_info) !== '' ? preg_split('/\R/', trim($this->ticket_info)) : [
                'Tiket '.$this->airline.' '.$this->routeLabel(),
                'Berangkat '.$this->depart_date?->translatedFormat('d M Y').($this->return_date ? ' · Kembali '.$this->return_date->translatedFormat('d M Y') : ''),
            ];
        } else {
            $lines = $this->flight?->ticketLines() ?: ['Tiket '.$this->flight?->airline.' '.$this->flight?->route_label];
        }
        if ($this->pnr) $lines[] = 'PNR : '.$this->pnr.' / '.str_pad((string) $this->pax_count, 2, '0', STR_PAD_LEFT).' PAX';

        return implode("\n", $lines);
    }

    /** Syarat & ketentuan invoice yang berlaku: hasil revisi terakhir, selain itu teks bawaan */
    public function invoiceTerms(): string
    {
        $details = $this->activeInvoice()?->details ?? [];

        return array_key_exists('terms', $details) ? (string) $details['terms'] : \App\Support\InvoiceTerms::FLIGHT_DEFAULT;
    }

    /** Penerima invoice: nama travel/perusahaan & penanggung jawab (null → pakai data akun) */
    public function billTo(): ?array
    {
        if (! $this->bill_name && ! $this->bill_company) return null;

        return [
            'company' => $this->bill_company,
            'name' => $this->bill_name,
            'address' => $this->bill_address,
            'phone' => $this->contact_phone,
            'email' => $this->contact_email,
        ];
    }

    /** Manifest diunggah/diganti pembeli setelah lunas, selama belum diterima admin dan e-ticket belum terbit */
    public function canUploadManifest(): bool
    {
        return $this->status === 'dibayar' && ! $this->manifest_accepted_at;
    }

    public function payableLabel(): string
    {
        return 'Tiket '.$this->airlineName().' '.$this->routeLabel().' ('.$this->code.')';
    }

    public function customerUrl(): string
    {
        return route('customer.flight-orders.show', $this);
    }

    public function getRouteKeyName(): string { return 'code'; }
}
