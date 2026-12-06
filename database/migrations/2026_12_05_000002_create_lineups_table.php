<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lineups', function (Blueprint $table) {
            $table->id('id_lineup');
            $table->foreignId('id_event')->constrained('events', 'id_event')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('nama_artis', 100)->index();
            $table->string('genre', 50);
            $table->string('panggung', 50);
            $table->dateTime('waktu_mulai');
            $table->dateTime('waktu_selesai');
            $table->unsignedInteger('urutan_tampil');
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE lineups ADD CONSTRAINT chk_lineups_waktu CHECK (waktu_selesai > waktu_mulai)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lineups');
    }
};
