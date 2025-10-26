<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->enum('status', ['hadir', 'terlambat', 'izin', 'sakit', 'alfa'])->default('hadir');
            $table->enum('status_absen', ['masuk', 'keluar', 'tidak masuk']);
            $table->timestampTz('waktu_masuk')->nullable();
            $table->timestampTz('waktu_keluar')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->foreignId('qrcode_masuk_id')->nullable()->constrained('qrcodes')->onDelete('set null');
            $table->foreignId('qrcode_keluar_id')->nullable()->constrained('qrcodes')->onDelete('set null');
            $table->text('keterangan')->nullable();
            $table->string('dokumen')->nullable();
            $table->timestamps(); // created_at = waktu input ke sistem
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensis');
    }
};
