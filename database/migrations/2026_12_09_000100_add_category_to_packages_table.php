<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Kategori paket: grup (bersama rombongan) | mandiri (hanya keluarga / tim sendiri). Paket lama = grup. */
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->string('category', 10)->default('grup')->after('slug')->index();
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};
