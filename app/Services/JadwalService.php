<?php

namespace App\Services;

use App\Models\JadwalKerja;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class JadwalService
{
    public static function generateDefaultSchedule($berlakuMulai): Collection
    {
        $awal = Carbon::parse($berlakuMulai);
        $akhir = $awal->copy()->endOfWeek(); // Minggu akhir minggu

        $hariList = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $jadwal = collect();

        foreach ($hariList as $hari) {
            $aturan = match($hari) {
                'jumat' => ['jam_masuk' => '08:00', 'jam_pulang' => '15:00', 'libur' => false],
                'sabtu' => ['jam_masuk' => '08:00', 'jam_pulang' => '12:00', 'libur' => false],
                'minggu' => ['jam_masuk' => null, 'jam_pulang' => null, 'libur' => true],
                default => ['jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
            };

            $jadwalModel = JadwalKerja::updateOrCreate(
                ['hari' => $hari, 'berlaku_mulai' => $berlakuMulai],
                [
                    'jam_masuk' => $aturan['jam_masuk'],
                    'jam_pulang' => $aturan['jam_pulang'],
                    'toleransi_terlambat' => '00:15:00',
                    'libur' => $aturan['libur'],
                    'keterangan' => null,
                    'berlaku_sampai' => $akhir->toDateString(), // ← tambahkan ini
                ]
            );

            $jadwal->push($jadwalModel);
        }

        return $jadwal;
    }
}
