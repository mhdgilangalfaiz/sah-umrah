<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda apakah harga paket sudah termasuk tiket pesawat PP.
 * Paket "tanpa tiket" (land arrangement) jauh lebih murah — jamaah bebas memilih kota & maskapai sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->boolean('includes_flight')->default(true)->after('airline');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('includes_flight');
        });
    }
};
