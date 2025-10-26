<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Carbon\Carbon;

$now = Carbon::now('Asia/Jakarta');
$awalMinggu = $now->copy()->startOfWeek()->toDateString();
$hariIni = strtolower($now->englishDayOfWeek);

$jadwal = App\Models\JadwalKerja::where('hari', $hariIni)
    ->where('berlaku_mulai', $awalMinggu)
    ->get();

echo "Checking jadwal for: ", $hariIni, " starting ", $awalMinggu, "\n";
if ($jadwal->isEmpty()) {
    echo "No jadwal rows found for this week.\n";
} else {
    echo $jadwal->toJson(JSON_PRETTY_PRINT), PHP_EOL;
}
