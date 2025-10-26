<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Index untuk tabel absensis
        Schema::table('absensis', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('created_at');
            $table->index('status');
            $table->index('status_absen');
        });

        // Index untuk tabel jadwal_kerjas
        Schema::table('jadwal_kerjas', function (Blueprint $table) {
            $table->index(['hari', 'berlaku_mulai']);
        });
    }

    public function down(): void
    {
        Schema::table('absensis', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropIndex(['created_at']);
            $table->dropIndex(['status']);
            $table->dropIndex(['status_absen']);
        });

        Schema::table('jadwal_kerjas', function (Blueprint $table) {
            $table->dropIndex(['hari', 'berlaku_mulai']);
        });
    }
};
