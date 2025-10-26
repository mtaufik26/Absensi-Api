<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JadwalKerja extends Model
{
    protected $table = 'jadwal_kerjas';
    use HasFactory;

    protected $fillable = [
        'hari',
        'jam_masuk',
        'jam_pulang',
        'toleransi_terlambat',
        'libur',
        'keterangan',
        'berlaku_mulai',
        'berlaku_sampai',
    ];

    protected $casts = [
        'berlaku_mulai' => 'date',
        'berlaku_sampai' => 'date',
        'libur' => 'boolean',
    ];
}
