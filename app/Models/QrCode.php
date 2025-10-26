<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QrCode extends Model
{
    use HasFactory;

    protected $table = 'qrcodes';

    protected $fillable = [
        'sequence_number',
        'token',
        'expired_at',
        'used_at',
        'is_active',
    ];

    protected $casts = [
        'expired_at' => 'datetime',
        'used_at' => 'datetime',
        'is_active' => 'boolean',
        'sequence_number' => 'integer',
    ];
}
