<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Carbon\Carbon;

$now = Carbon::now('Asia/Jakarta');
$awalMinggu = $now->copy()->startOfWeek()->toDateString();

$hariList = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];

foreach ($hariList as $hari) {
    $aturan = match($hari) {
        'jumat' => ['jam_masuk' => '08:00', 'jam_pulang' => '15:00', 'libur' => false],
        'sabtu' => ['jam_masuk' => '08:00', 'jam_pulang' => '12:00', 'libur' => false],
        'minggu' => ['jam_masuk' => null, 'jam_pulang' => null, 'libur' => true],
        default => ['jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'libur' => false],
    };

    $jadwal = App\Models\JadwalKerja::updateOrCreate(
        [
            'hari' => $hari,
            'berlaku_mulai' => $awalMinggu
        ],
        [
            'jam_masuk' => $aturan['jam_masuk'],
            'jam_pulang' => $aturan['jam_pulang'],
            'toleransi_terlambat' => '00:15:00',
            'libur' => $aturan['libur'],
            'keterangan' => null,
        ]
    );

    echo "Upserted: ", $jadwal->hari, " - ", $jadwal->berlaku_mulai, "\n";
}

echo "Seeding complete.\n";
