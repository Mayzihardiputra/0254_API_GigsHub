<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel users sesuai Kamus Data SRS GigsHub.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id('id_user');
            $table->string('nama', 100);
            $table->string('email', 150)->unique();
            $table->string('password_hash', 255);
            $table->string('no_telepon', 20)->nullable();
            $table->enum('role', ['USER', 'ORGANIZER'])->default('USER');
            $table->string('refresh_token_hash', 255)->nullable();
            $table->timestamps();
        });

        // Tabel bawaan Laravel untuk session (SESSION_DRIVER=database); bukan bagian dari 6 entitas SRS.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
