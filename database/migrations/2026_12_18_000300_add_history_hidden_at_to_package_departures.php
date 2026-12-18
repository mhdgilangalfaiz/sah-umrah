<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histori keberangkatan yang sudah lewat bisa dibersihkan dari Monitor Keberangkatan (manual / otomatis 1–2 minggu).
 * Jadwal tanpa pesanan dihapus permanen; jadwal yang punya pesanan hanya disembunyikan dari daftar
 * karena pesanan, pembayaran & invoice jamaah wajib tetap tersimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('package_departures', function (Blueprint $table) {
            $table->timestamp('history_hidden_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('package_departures', function (Blueprint $table) {
            $table->dropColumn('history_hidden_at');
        });
    }
};
