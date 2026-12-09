<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Siaran agen bisa lewat WhatsApp, Email, atau keduanya (agen tanpa nomor WA tetap terjangkau lewat email).
 * Satu baris penerima = satu agen × satu saluran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_broadcasts', function (Blueprint $table) {
            $table->string('channel', 10)->default('wa')->after('item_id'); // wa | email | keduanya
        });
        Schema::table('agent_broadcast_recipients', function (Blueprint $table) {
            $table->string('channel', 10)->default('wa')->after('name'); // wa | email
            $table->string('email')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('agent_broadcast_recipients', fn (Blueprint $table) => $table->dropColumn(['channel', 'email']));
        Schema::table('agent_broadcasts', fn (Blueprint $table) => $table->dropColumn('channel'));
    }
};
