<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\QrCode;
use Carbon\Carbon;

class DeleteExpiredQrCodes extends Command
{
    protected $signature = 'qrcode:clean';
    protected $description = 'Hapus QR Code yang sudah expired dan belum digunakan';

    public function handle()
    {
        $now = now();
        $count = QrCode::where('expired_at', '<', $now)
            ->whereNull('used_at')
            ->delete();

        $this->info("{$count} QR Code expired dihapus.");
    }
}
