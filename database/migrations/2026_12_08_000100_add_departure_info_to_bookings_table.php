<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Info keberangkatan yang dikirim admin ke jamaah setelah pesanan lunas:
 * waktu & lokasi berkumpul, tautan peta, info penerbangan, catatan (mis. perlengkapan yang dibawa).
 * Disimpan sebagai JSON: meeting_at, meeting_point, maps_url, flight_info, notes, sent_at, sent_by.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('departure_info')->nullable()->after('invoice_meta');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('departure_info');
        });
    }
};
