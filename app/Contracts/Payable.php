<?php

namespace App\Contracts;

use App\Models\Payment;

/**
 * Kontrak untuk semua yang dapat dibayar lewat gateway: Booking (umrah), FlightOrder, VisaApplication.
 */
interface Payable
{
    /** Sisa tagihan yang belum dibayar */
    public function outstandingAmount(): int;

    /** Nominal minimum untuk pembayaran berikutnya (mis. deposit awal umrah) */
    public function minimumPayment(): int;

    /** Apakah pelanggan boleh memilih nominal sendiri (cicilan fleksibel) */
    public function allowsCustomAmount(): bool;

    /** Apakah saat ini boleh membuat transaksi pembayaran baru */
    public function canBePaid(): bool;

    /** Batas waktu VA/QRIS untuk pembayaran ini */
    public function paymentExpiry(): \Carbon\CarbonInterface;

    /**
     * Apakah pesanan masih boleh MENERIMA dana masuk (pesanan masih hidup). Berbeda dengan canBePaid():
     * VA yang dibuat saat pesanan aktif tetap sah dibayar meski batas waktunya baru saja lewat, tetapi
     * dana untuk pesanan yang sudah batal/kedaluwarsa tidak boleh menghidupkan pesanan itu lagi.
     */
    public function acceptsPayment(): bool;

    /**
     * Dipanggil (di dalam transaksi DB) setelah pembayaran dinyatakan sukses.
     * $amount = bagian yang dihitung ke pesanan (≤ sisa tagihan); null = seluruh nominal pembayaran.
     */
    public function applyPayment(Payment $payment, ?int $amount = null): void;

    public function payableLabel(): string;

    public function customerUrl(): string;
}
