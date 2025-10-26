<?php

namespace App\Http\Controllers;

use App\Models\QrCode;
use Illuminate\Http\Request;
use Carbon\Carbon;

class QrCodeController extends Controller
{
    // Generate QR Codo
    public function generateQrToken(Request $request)
    {
        $now = now();

        //Hapus QR Code yang sudah expired dan belum digunakan
        QrCode::where('expired_at', '<', $now)
            ->whereNull('used_at')
            ->delete();

        //Buat QR Code baru (tanpa mengganti yang lama)
        $uniqueNumber = random_int(10000000, 99999999);

        //Simpan dulu untuk dapatkan ID
        $qr = QrCode::create([
            'sequence_number' => 0, // sementara
            'token' => '',
            'expired_at' => $now->copy()->addSeconds(15),
            'used_at' => null,
            'is_active' => true,
        ]);

        //Setelah tersimpan, gunakan ID sebagai sequence_number
        $sequence = $qr->id;
        $token = "({$sequence}){$uniqueNumber}";

        //Update record dengan sequence_number dan token final
        $qr->update([
            'sequence_number' => $sequence,
            'token' => $token,
        ]);

        return response()->json([
            'token' => $token,
            'expired_at' => $qr->expired_at->toIso8601String(),
        ]);
    }
}
