<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id('id_order');
            $table->string('kode_order', 30)->unique();
            $table->foreignId('id_user')->constrained('users', 'id_user')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('id_kategori_tiket')->constrained('ticket_categories', 'id_kategori_tiket')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedTinyInteger('jumlah_tiket');
            $table->decimal('harga_satuan', 12, 2);
            $table->decimal('total_harga', 12, 2);
            $table->enum('status_order', ['MENUNGGU_PEMBAYARAN', 'LUNAS', 'DIBATALKAN', 'KEDALUWARSA'])
                ->default('MENUNGGU_PEMBAYARAN');
            $table->dateTime('batas_pembayaran');
            $table->dateTime('tanggal_bayar')->nullable();
            $table->string('kode_eticket', 40)->nullable()->unique();
            $table->enum('status_checkin', ['BELUM', 'SUDAH'])->default('BELUM');
            $table->dateTime('waktu_checkin')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE orders
                ADD CONSTRAINT chk_orders_jumlah CHECK (jumlah_tiket >= 1),
                ADD CONSTRAINT chk_orders_harga CHECK (harga_satuan >= 0),
                ADD CONSTRAINT chk_orders_total CHECK (total_harga >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
