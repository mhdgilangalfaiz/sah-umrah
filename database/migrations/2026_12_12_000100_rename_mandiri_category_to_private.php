<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Kategori paket "Umrah Mandiri" berganti nama menjadi "Umrah Private" (kunci: mandiri → private). */
    public function up(): void
    {
        DB::table('packages')->where('category', 'mandiri')->update(['category' => 'private']);
    }

    public function down(): void
    {
        DB::table('packages')->where('category', 'private')->update(['category' => 'mandiri']);
    }
};
