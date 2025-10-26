<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('foto')->nullable();
            $table->string('nip')->unique()->nullable();
            $table->string('nomor_hp')->nullable();
            $table->enum('role', ['admin', 'pegawai'])->default('pegawai');
            $table->text('alamat')->nullable();
            $table->date('tanggal_lahir')->nullable(); // Tambahan tanggal lahir
            $table->enum('jenis_kelamin', ['laki-laki', 'perempuan'])->nullable(); // Tambahan jenis kelamin
            $table->string('device_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('password_changed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
