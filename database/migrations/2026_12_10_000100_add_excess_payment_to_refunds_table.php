<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda refund "dana kelebihan": uang yang masuk lewat gateway tetapi TIDAK dihitung ke total dibayar pesanan
 * (pembayaran ganda setelah lunas, kelebihan dari sisa tagihan, atau pembayaran atas pesanan yang sudah batal/kedaluwarsa).
 * Menyetujui refund jenis ini tidak boleh mengurangi total dibayar pesanan lagi.
 * Sebelumnya dikenali dari teks alasan ("ganda") yang bisa ditulis pelanggan sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->boolean('excess_payment')->default(false)->after('passenger_ids');
        });

        // refund otomatis lama (dibuat sistem saat pembayaran ganda terdeteksi)
        DB::table('refunds')->where('reason', 'like', 'Pembayaran ganda terdeteksi otomatis%')->where('bank_name', '-')
            ->update(['excess_payment' => true]);
    }

    public function down(): void
    {
        Schema::table('refunds', fn (Blueprint $table) => $table->dropColumn('excess_payment'));
    }
};
