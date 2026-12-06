<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id('id_event');
            $table->foreignId('id_organizer')->constrained('users', 'id_user')
                ->cascadeOnUpdate()->restrictOnDelete();
            $table->string('judul', 150)->index();
            $table->text('deskripsi');
            $table->string('genre', 50)->index();
            $table->string('nama_venue', 150);
            $table->string('kota', 100)->index();
            $table->string('alamat_venue', 255);
            $table->dateTime('tanggal_mulai');
            $table->dateTime('tanggal_selesai');
            $table->string('poster_url', 255)->nullable();
            $table->enum('status', ['DRAFT', 'PUBLISHED', 'SELESAI', 'DIBATALKAN'])->default('DRAFT');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE events ADD CONSTRAINT chk_events_tanggal CHECK (tanggal_selesai >= tanggal_mulai)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
