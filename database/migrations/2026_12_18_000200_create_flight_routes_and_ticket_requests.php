<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alur tiket baru (18/12/2026): admin hanya mengisi maskapai + rute & harga perkiraan (tanpa stok seat).
 * Pelanggan mengajukan permohonan (tanggal, asal, tujuan, jumlah penumpang), admin menetapkan harga final,
 * lalu invoice terbit dan alur bayar → manifest → e-ticket berjalan seperti sebelumnya.
 * Pesanan lama yang terhubung ke jadwal seat (flights) tetap tersimpan & bisa diproses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flight_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('airline_id')->constrained()->cascadeOnDelete();
            $table->string('origin_country', 40);      // pelanggan bebas memilih bandara mana pun di negara ini
            $table->string('destination_code', 5);    // bandara tujuan pilihan admin
            $table->unsignedBigInteger('price_oneway'); // perkiraan per penumpang
            $table->unsignedBigInteger('price_pp')->nullable();
            $table->string('note', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'airline_id']);
        });

        Schema::table('flight_orders', function (Blueprint $table) {
            $table->foreignId('flight_id')->nullable()->change();
            $table->foreignId('flight_route_id')->nullable()->after('flight_id')->constrained()->nullOnDelete();
            $table->string('airline', 80)->nullable()->after('flight_route_id');
            $table->string('origin_code', 5)->nullable()->after('airline');
            $table->string('destination_code', 5)->nullable()->after('origin_code');
            $table->string('trip_type', 10)->nullable()->after('destination_code');
            $table->date('depart_date')->nullable()->after('trip_type');
            $table->date('return_date')->nullable()->after('depart_date');
            $table->text('request_note')->nullable()->after('return_date');
            $table->unsignedBigInteger('estimated_unit_price')->nullable()->after('request_note');
            $table->text('ticket_info')->nullable()->after('estimated_unit_price'); // jadwal/no. flight dari admin, tampil di invoice
            $table->text('price_note')->nullable()->after('ticket_info');           // catatan admin saat menetapkan harga / menolak
            $table->timestamp('priced_at')->nullable()->after('price_note');
            $table->foreignId('priced_by')->nullable()->after('priced_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('flight_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('flight_route_id');
            $table->dropConstrainedForeignId('priced_by');
            $table->dropColumn(['airline', 'origin_code', 'destination_code', 'trip_type', 'depart_date', 'return_date',
                'request_note', 'estimated_unit_price', 'ticket_info', 'price_note', 'priced_at']);
        });
        Schema::dropIfExists('flight_routes');
    }
};
