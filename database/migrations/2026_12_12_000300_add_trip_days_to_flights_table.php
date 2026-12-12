<?php

use App\Models\Flight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lama perjalanan tiket PP dalam hari ("12D" = berangkat tgl 1, terbang pulang tgl 12).
 * Dihitung otomatis saat tiket disimpan (lihat Flight::booted) → dipakai filter "berapa hari" di halaman tiket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            $table->unsignedSmallInteger('trip_days')->nullable()->index()->after('return_arrive_at');
        });

        Flight::query()->where('trip_type', 'pp')->whereNotNull('return_depart_at')->each(function (Flight $f) {
            $f->forceFill(['trip_days' => Flight::tripDaysBetween($f->depart_at, $f->return_depart_at)])->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            $table->dropIndex(['trip_days']);
            $table->dropColumn('trip_days');
        });
    }
};
