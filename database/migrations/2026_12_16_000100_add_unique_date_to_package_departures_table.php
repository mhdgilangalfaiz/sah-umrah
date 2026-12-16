<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu paket hanya punya satu jadwal per tanggal. Umrah Private membuat jadwal otomatis untuk tanggal pilihan jamaah;
 * tanpa indeks unik, dua pemesanan pada detik yang sama bisa membuat dua jadwal kembar.
 * firstOrCreate memakai indeks ini untuk mengambil jadwal yang sudah dibuat pemesanan lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        $dupes = DB::table('package_departures')->select('package_id', 'departure_date')
            ->groupBy('package_id', 'departure_date')->havingRaw('count(*) > 1')->get();
        if ($dupes->isNotEmpty()) {
            throw new RuntimeException('Ada jadwal keberangkatan kembar (paket + tanggal yang sama): '
                .$dupes->map(fn ($d) => "paket #{$d->package_id} tgl {$d->departure_date}")->implode(', ')
                .'. Gabungkan/hapus jadwal kembar di menu Keberangkatan lalu jalankan migrate lagi.');
        }

        Schema::table('package_departures', function (Blueprint $table) {
            $table->unique(['package_id', 'departure_date']);
        });
    }

    public function down(): void
    {
        Schema::table('package_departures', function (Blueprint $table) {
            $table->dropUnique(['package_id', 'departure_date']);
        });
    }
};
