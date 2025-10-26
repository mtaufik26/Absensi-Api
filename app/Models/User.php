<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'nama',
        'email',
        'password',
        'foto',
        'nip',
        'nomor_hp',
        'role',
        'alamat',
        'tanggal_lahir',
        'jenis_kelamin',
        'device_id',
        'is_active',
        'email_verified_at',
        'password_changed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'tanggal_lahir' => 'date',
    ];

    // Relasi: 1 user punya banyak absensi
    public function absensis()
    {
        return $this->hasMany(Absensi::class);
    }
    public function alerts()
    {
        return $this->hasMany(SystemAlert::class);
    }
}
