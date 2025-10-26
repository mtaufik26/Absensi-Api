<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Absensi extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'status',
        'status_absen',
        'waktu_masuk',
        'waktu_keluar',
        'latitude',
        'longitude',
        'qrcode_masuk_id',
        'qrcode_keluar_id',
        'keterangan',
        'dokumen',
    ];

    protected $casts = [
        'waktu_masuk' => 'datetime',
        'waktu_keluar' => 'datetime',
    ];


    // Tambahkan accessor
    public function getDurasiKerjaAttribute()
    {
        if (!$this->waktu_masuk || !$this->waktu_keluar) {
            return '-';
        }
        $diff = $this->waktu_keluar->diff($this->waktu_masuk);
        return $diff->format('%h jam %i menit');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function qrcodeMasuk()
    {
        return $this->belongsTo(QrCode::class, 'qrcode_masuk_id');
    }

    public function qrcodeKeluar()
    {
        return $this->belongsTo(QrCode::class, 'qrcode_keluar_id');
    }
}
