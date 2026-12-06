<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id('id_kategori_tiket');
            $table->foreignId('id_event')->constrained('events', 'id_event')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->string('nama_kategori', 50);
            $table->decimal('harga', 12, 2);
            $table->unsignedInteger('kuota');
            $table->unsignedInteger('terjual')->default(0);
            $table->unsignedTinyInteger('maks_per_pesanan')->default(5);
            $table->dateTime('mulai_jual');
            $table->dateTime('akhir_jual');
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['id_event', 'nama_kategori']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE ticket_categories
                ADD CONSTRAINT chk_tc_harga CHECK (harga >= 0),
                ADD CONSTRAINT chk_tc_kuota CHECK (kuota >= 1),
                ADD CONSTRAINT chk_tc_terjual CHECK (terjual <= kuota),
                ADD CONSTRAINT chk_tc_maks CHECK (maks_per_pesanan BETWEEN 1 AND 10),
                ADD CONSTRAINT chk_tc_jual CHECK (akhir_jual > mulai_jual)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_categories');
    }
};
