<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\JadwalKerja;
use Carbon\Carbon;

class JadwalKerjaSeeder extends Seeder
{
    public function run()
    {
        $awalMinggu = Carbon::now()->startOfWeek();

        $jadwalDefault = [
            ['hari' => 'senin',    'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
            ['hari' => 'selasa',   'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
            ['hari' => 'rabu',     'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
            ['hari' => 'kamis',    'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
            ['hari' => 'jumat',    'jam_masuk' => '08:00', 'jam_pulang' => '15:00', 'libur' => false],
            ['hari' => 'sabtu',    'jam_masuk' => '08:00', 'jam_pulang' => '12:00', 'libur' => false],
            ['hari' => 'minggu',   'jam_masuk' => null,    'jam_pulang' => null,    'libur' => true],
        ];

        foreach ($jadwalDefault as $item) {
            JadwalKerja::create([
                'hari' => $item['hari'],
                'jam_masuk' => $item['jam_masuk'],
                'jam_pulang' => $item['jam_pulang'],
                'toleransi_terlambat' => '00:15:00',
                'libur' => $item['libur'],
                'keterangan' => null,
                'berlaku_mulai' => $awalMinggu,
            ]);
        }
    }
}
