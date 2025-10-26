<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\User;
use App\Models\QrCode;
use Illuminate\Http\Request;
use Carbon\Carbon;


class DashboardController extends Controller
{

    // Dashboard Admin dengan Grafik Detail
    public function adminDashboard(Request $request)
    {
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();
        $startOfWeek = $now->copy()->startOfWeek();
        $endOfWeek = $now->copy()->endOfWeek();

        // === 1. Statistik Kehadiran Hari Ini ===
        $absensiHariIni = Absensi::whereDate('created_at', $today)->get();
        $statistik = [
            'hadir' => $absensiHariIni->where('status', 'hadir')->count(),
            'terlambat' => $absensiHariIni->where('status', 'terlambat')->count(),
            'izin' => $absensiHariIni->where('status', 'izin')->count(),
            'sakit' => $absensiHariIni->where('status', 'sakit')->count(),
            'alfa' => $absensiHariIni->where('status', 'alfa')->count(),
        ];
        $totalPegawai = User::where('role', 'pegawai')->count();
        $totalAbsenHariIni = array_sum($statistik);
        $persentaseKehadiran = $totalPegawai > 0 ? round(($totalAbsenHariIni / $totalPegawai) * 100, 2) : 0;

        // === 2. Grafik Kehadiran Harian (7 Hari Terakhir) ===
        $grafikKehadiran = $this->getGrafikKehadiranHarian();

        // === 3. Grafik Distribusi Status Absen (Minggu Ini) ===
        $grafikDistribusi = $this->getGrafikDistribusiStatus();

        // === 4. Grafik Tren Keterlambatan Mingguan (4 Minggu Terakhir) ===
        $grafikKeterlambatan = $this->getGrafikKeterlambatanMingguan();

        // === 5. Peta Lokasi Absen Terakhir (10 Data Terbaru) ===
        $lokasiAbsen = Absensi::with('user')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($absen) {
                return [
                    'lat' => (float) $absen->latitude,
                    'lng' => (float) $absen->longitude,
                    'pegawai' => $absen->user->nama ?? 'Unknown',
                    'waktu' => $absen->created_at->format('d M Y H:i'),
                    'status' => $absen->status,
                ];
            });

        // === 6. Aktivitas Terbaru (Log Absen) ===
        $aktivitasTerbaru = Absensi::with('user')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($absen) {
                return [
                    'id' => $absen->id,
                    'pegawai' => $absen->user->nama ?? 'Unknown',
                    'status' => $absen->status,
                    'waktu' => $absen->created_at->format('H:i'),
                    'lokasi' => $absen->latitude ? "Lat: {$absen->latitude}, Lng: {$absen->longitude}" : 'Tidak ada lokasi',
                ];
            });

        // === 7. Ringkasan Data Pegawai ===
        $jumlahPegawai = [
            'total' => $totalPegawai,
            'aktif' => User::where('role', 'pegawai')->where('is_active', true)->count(),
            'tidak_aktif' => User::where('role', 'pegawai')->where('is_active', false)->count(),
        ];

        // === 8. Notifikasi Sistem (Alerts) – 5 Terbaru ===
        $alerts = \App\Models\SystemAlert::with('user')
            ->where('is_read', false)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($alert) {
                return [
                    'id' => $alert->id,
                    'type' => $alert->type,
                    'message' => $alert->message,
                    'user' => $alert->user ? $alert->user->nama : 'Sistem',
                    'created_at' => $alert->created_at->format('d M Y H:i'),
                ];
            });

        // === 9. Metadata Waktu ===
        $periode = [
            'hari_ini' => $today,
        ];

        // === 11. Daftar Pegawai yang Belum Absen Hari Ini ===
        $pegawaiHariIni = Absensi::whereDate('created_at', $today)
            ->pluck('user_id')
            ->toArray();

        $pegawaiBelumAbsen = User::where('role', 'pegawai')
            ->where('is_active', true)
            ->when(!empty($pegawaiHariIni), function ($query) use ($pegawaiHariIni) {
                $query->whereNotIn('id', $pegawaiHariIni);
            })
            ->get()
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'nama' => $user->nama,
                    'nip' => $user->nip,
                    'email' => $user->email,
                ];
            });

        // === 12. Pegawai dengan Kehadiran Terbaik & Terburuk (Minggu Ini) ===
        $absensiMingguIni = Absensi::with('user')
            ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->get();

        // Hitung kehadiran per pegawai (hadir + terlambat = hadir)
        $kehadiranMap = [];
        foreach ($absensiMingguIni as $absen) {
            if (in_array($absen->status, ['hadir', 'terlambat'])) {
                $kehadiranMap[$absen->user_id] = ($kehadiranMap[$absen->user_id] ?? 0) + 1;
            }
        }

        // Ambil semua pegawai aktif
        $semuaPegawaiAktif = User::where('role', 'pegawai')
            ->where('is_active', true)
            ->pluck('id')
            ->toArray();

        // Pastikan semua pegawai ada di map (minimal 0)
        foreach ($semuaPegawaiAktif as $id) {
            if (!isset($kehadiranMap[$id])) {
                $kehadiranMap[$id] = 0;
            }
        }

        // Urutkan
        arsort($kehadiranMap); // Terbaik di atas
        $terbaikId = key($kehadiranMap);
        $terburukId = array_key_last($kehadiranMap);

        $pegawaiTerbaik = User::find($terbaikId);
        $pegawaiTerburuk = User::find($terburukId);

        $kehadiranTerbaik = [
            'pegawai' => $pegawaiTerbaik ? [
                'id' => $pegawaiTerbaik->id,
                'nama' => $pegawaiTerbaik->nama,
                'nip' => $pegawaiTerbaik->nip,
            ] : null,
            'jumlah_hadir' => $kehadiranMap[$terbaikId] ?? 0,
        ];

        $kehadiranTerburuk = [
            'pegawai' => $pegawaiTerburuk ? [
                'id' => $pegawaiTerburuk->id,
                'nama' => $pegawaiTerburuk->nama,
                'nip' => $pegawaiTerburuk->nip,
            ] : null,
            'jumlah_hadir' => $kehadiranMap[$terburukId] ?? 0,
        ];

        // === Kembalikan Semua Data ===
        return response()->json([
            'success' => true,
            'data' => [
                // 1
                'statistik_hari_ini' => $statistik,
                'persentase_kehadiran' => $persentaseKehadiran,

                // 2
                'grafik_kehadiran_harian' => $grafikKehadiran,

                // 3
                'grafik_distribusi_status' => $grafikDistribusi,

                // 4
                'grafik_keterlambatan_mingguan' => $grafikKeterlambatan,

                // 5
                'lokasi_absen' => $lokasiAbsen,

                // 6
                'aktivitas_terbaru' => $aktivitasTerbaru,

                // 7
                'jumlah_pegawai' => $jumlahPegawai,

                // 8
                'alerts' => $alerts,

                // 9
                'periode' => $periode,

                // 11
                'pegawai_belum_absen' => $pegawaiBelumAbsen,

                // 12
                'kehadiran_terbaik' => $kehadiranTerbaik,
                'kehadiran_terburuk' => $kehadiranTerburuk,
            ]
        ]);
    }


    // Dashboard Pegawai
    public function pegawaiDashboard(Request $request)
    {
        $user = $request->user();
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();
        $startOfWeek = $now->copy()->startOfWeek()->toDateString();

        // 1. Status Absen Hari Ini
        $absenHariIni = Absensi::where('user_id', $user->id)
            ->whereDate('created_at', $today)
            ->first();

        $statusAbsen = $absenHariIni ? [
            'sudah_absen' => true,
            'status' => $absenHariIni->status,
            'status_absen' => $absenHariIni->status_absen,
            'waktu_masuk' => $absenHariIni->waktu_masuk,
            'waktu_keluar' => $absenHariIni->waktu_keluar,
            'durasi_kerja' => $absenHariIni->durasi_kerja,
        ] : [
            'sudah_absen' => false,
            'status' => null,
            'status_absen' => null,
            'waktu_masuk' => null,
            'waktu_keluar' => null,
            'durasi_kerja' => '-',
        ];

        // 2. Jadwal Minggu Ini
        $jadwal = \App\Models\JadwalKerja::where('berlaku_mulai', $startOfWeek)->get();

        // Jika jadwal kosong, generate default DAN ambil datanya dalam 1 query
        if ($jadwal->isEmpty()) {
            $jadwal = \App\Services\JadwalService::generateDefaultSchedule($startOfWeek);
        }

        // Filter jadwal mulai hari ini
        $hariIni = strtolower($now->englishDayOfWeek);
        $urutanHari = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $indexHariIni = array_search($hariIni, $urutanHari);

        $jadwalMingguIni = $jadwal->filter(function ($item) use ($urutanHari, $indexHariIni) {
            $indexItem = array_search($item->hari, $urutanHari);
            return $indexItem >= $indexHariIni;
        })->map(function ($item) {
            return [
                'hari' => $item->hari,
                'jam_masuk' => $item->jam_masuk,
                'jam_pulang' => $item->jam_pulang,
                'libur' => (bool) $item->libur,
                'keterangan' => $item->keterangan,
            ];
        });

        // 3. Riwayat Absen Minggu Ini
        $riwayatMingguIni = Absensi::where('user_id', $user->id)
            ->whereBetween('created_at', [$startOfWeek, $now])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($absen) {
                return [
                    'tanggal' => $absen->created_at->format('d M Y'),
                    'status' => $absen->status,
                    'status_absen' => $absen->status_absen,
                    'waktu_masuk' => $absen->waktu_masuk,
                    'waktu_keluar' => $absen->waktu_keluar,
                ];
            });

        // 4. Notifikasi Alert
        $alerts = \App\Models\SystemAlert::where('user_id', $user->id)
            ->where('is_read', false)
            ->orderBy('created_at', 'desc')
            ->limit(3)
            ->get()
            ->map(function ($alert) {
                return [
                    'message' => $alert->message,
                    'created_at' => $alert->created_at->format('d M Y H:i'),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'pegawai' => [
                    'id' => $user->id,
                    'nama' => $user->nama,
                    'nip' => $user->nip,
                ],
                'user' => [
                    'nama' => $user->nama,
                    'email' => $user->email,
                    'password_changed_at' => $user->password_changed_at?->format('d M Y H:i'),
                ],
                'status_absen_hari_ini' => $statusAbsen,
                'jadwal_minggu_ini' => $jadwalMingguIni,
                'riwayat_minggu_ini' => $riwayatMingguIni,
                'hari_ini' => $hariIni,
                'alerts' => $alerts,
            ]
        ]);
    }

    // Di AuthController atau DashboardController
    public function markAlertAsRead(Request $request, $id)
    {
        $alert = \App\Models\SystemAlert::where('user_id', $request->user()->id)
            ->findOrFail($id);
        $alert->is_read = true;
        $alert->save();
        return response()->json(['success' => true]);
    }

    public function getAlerts(Request $request)
    {
        $alerts = \App\Models\SystemAlert::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'message' => $a->message,
                'created_at' => $a->created_at->toIso8601String(),
                'is_read' => (bool) $a->is_read,
            ]);

        return response()->json(['success' => true, 'data' => $alerts]);
    }


    // Endpoint khusus untuk mendapatkan QR Code aktif (untuk halaman dashboard admin)
    public function getActiveQrCode()
    {
        $now = Carbon::now('Asia/Jakarta');

        $qrAktif = QrCode::where('expired_at', '>', $now)
            ->where('is_active', true)
            ->first();

        if ($qrAktif) {
            return response()->json([
                'success' => true,
                'data' => [
                    'token' => $qrAktif->token,
                    'expired_at' => $qrAktif->expired_at->toIso8601String(),
                    'is_active' => true,
                ]
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'token' => null,
                'expired_at' => null,
                'is_active' => false,
                'message' => 'Tidak ada QR Code aktif.'
            ]
        ]);
    }


    // Grafik 1: Kehadiran Harian (7 hari terakhir)
    private function getGrafikKehadiranHarian()
    {
        $now = Carbon::now('Asia/Jakarta');
        $labels = [];
        $data = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = $now->copy()->subDays($i);
            $labels[] = $date->format('d M');
            $count = Absensi::whereDate('created_at', $date->toDateString())->count();
            $data[] = $count;
        }

        return [
            'labels' => $labels,
            'datasets' => [[
                'label' => 'Jumlah Absen',
                'data' => $data,
                'backgroundColor' => 'rgba(79, 70, 229, 0.2)',
                'borderColor' => '#4F46E5',
                'borderWidth' => 2,
                'fill' => true,
            ]]
        ];
    }


    // Grafik 2: Distribusi Status Absen (Minggu Ini)
    private function getGrafikDistribusiStatus()
    {
        $now = Carbon::now('Asia/Jakarta');
        $startOfWeek = $now->copy()->startOfWeek();
        $endOfWeek = $now->copy()->endOfWeek();

        $absensiMingguIni = Absensi::whereBetween('created_at', [$startOfWeek, $endOfWeek])->get();

        $statusCount = [
            'hadir' => $absensiMingguIni->where('status', 'hadir')->count(),
            'terlambat' => $absensiMingguIni->where('status', 'terlambat')->count(),
            'izin' => $absensiMingguIni->where('status', 'izin')->count(),
            'sakit' => $absensiMingguIni->where('status', 'sakit')->count(),
            'alfa' => $absensiMingguIni->where('status', 'alfa')->count(),
        ];

        $labels = [];
        $data = [];
        $colors = ['#10B981', '#F59E0B', '#3B82F6', '#EF4444', '#6B7280'];

        foreach ($statusCount as $status => $count) {
            if ($count > 0) {
                $labels[] = ucfirst($status);
                $data[] = $count;
            }
        }

        return [
            'labels' => $labels,
            'datasets' => [[
                'data' => $data,
                'backgroundColor' => array_slice($colors, 0, count($data)),
                'borderColor' => '#FFFFFF',
                'borderWidth' => 2,
            ]]
        ];
    }


    // Grafik 3: Tren Keterlambatan Mingguan (4 minggu terakhir)
    private function getGrafikKeterlambatanMingguan()
    {
        $now = Carbon::now('Asia/Jakarta');
        $labels = [];
        $data = [];

        for ($i = 3; $i >= 0; $i--) {
            $startWeek = $now->copy()->subWeeks($i)->startOfWeek();
            $endWeek = $startWeek->copy()->endOfWeek();
            $labels[] = "Minggu " . $startWeek->format('d M') . ' - ' . $endWeek->format('d M');
            $terlambatCount = Absensi::where('status', 'terlambat')
                ->whereBetween('created_at', [$startWeek, $endWeek])
                ->count();
            $data[] = $terlambatCount;
        }

        return [
            'labels' => $labels,
            'datasets' => [[
                'label' => 'Jumlah Terlambat',
                'data' => $data,
                'backgroundColor' => 'rgba(245, 158, 11, 0.3)',
                'borderColor' => '#F59E0B',
                'borderWidth' => 2,
                'fill' => true,
            ]]
        ];
    }
}
