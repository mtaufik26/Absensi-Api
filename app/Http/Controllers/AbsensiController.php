<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\QrCode;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\JadwalKerja;
use Illuminate\Support\Facades\Storage;
use App\Exports\AbsensiExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;

class AbsensiController extends Controller
{

    // List & Filter Absensi (Admin)
    public function index(Request $request)
    {
            $query = \App\Models\Absensi::with('user'); // ambil juga data user

            // Filter berdasarkan nama pegawai / email / NIP
            if ($request->filled('search')) {
                $search = $request->search;
                $query->whereHas('user', function ($q) use ($search) {
                    $q->where('nama', 'like', "%$search%")
                    ->orWhere('email', 'like', "%$search%")
                    ->orWhere('nip', 'like', "%$search%");
                });
            }

            // Filter berdasarkan jenis absen (hadir, izin, sakit, dll)
            if ($request->filled('status_absen')) {
                $query->where('status_absen', $request->status_absen);
            }

            // Filter berdasarkan status masuk/keluar
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            // Filter berdasarkan tanggal spesifik
            if ($request->filled('tanggal')) {
                $query->whereDate('waktu_masuk', $request->tanggal);
            }

            // Filter berdasarkan rentang tanggal
            if ($request->filled('tanggal_awal') && $request->filled('tanggal_akhir')) {
                $query->whereBetween('waktu_masuk', [$request->tanggal_awal, $request->tanggal_akhir]);
            }

            // Filter lokasi (jika ada)
            if ($request->filled('latitude') && $request->filled('longitude')) {
                $query->where('latitude', $request->latitude)
                ->where('longitude', $request->longitude);
            }

            // Urutkan berdasarkan waktu terbaru
            $absensi = $query->orderBy('waktu_masuk', 'desc')->paginate(10);

            $absensi = $absensi->map(function ($absen) {
                if ($absen->waktu_masuk && $absen->waktu_keluar) {
                    $masuk = Carbon::parse($absen->waktu_masuk);
                $keluar = Carbon::parse($absen->waktu_keluar);
                $absen->durasi_kerja = $keluar->diff($masuk)->format('%h jam %i menit');
            } else {
                $absen->durasi_kerja = '-';
            }
            return $absen;
        });

        return response()->json([
            'success' => true,
            'message' => 'Data absensi berhasil diambil',
            'data' => $absensi,
        ]);
    }

    // Absen Hadir (Masuk) (Pegawai)
    public function absenHadirMasuk(Request $request)
    {
        $request->validate([
            'qrcode_token' => 'required|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        $user = $request->user();
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();

        // Cek apakah sudah absen hari ini
        if (Absensi::where('user_id', $user->id)->whereDate('waktu_masuk', Carbon::now('Asia/Jakarta')->toDateString())->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda sudah melakukan absen hari ini.',
            ], 400);
        }

        // Validasi QR Code
        $qrcode = QrCode::where('token', $request->qrcode_token)
            ->where('expired_at', '>', $now)
            ->first();

        if (!$qrcode) {
            return response()->json([
                'status' => 'error',
                'message' => 'QR Code tidak valid atau sudah kadaluarsa.',
            ], 400);
        }

        // === INTEGRASI DENGAN JADWAL KERJA ===
        // Map English day names to Indonesian day names because schedules are stored as 'senin','selasa',...
        $english = strtolower($now->englishDayOfWeek); // 'monday', 'tuesday', etc.
        $dayMap = [
            'monday' => 'senin',
            'tuesday' => 'selasa',
            'wednesday' => 'rabu',
            'thursday' => 'kamis',
            'friday' => 'jumat',
            'saturday' => 'sabtu',
            'sunday' => 'minggu',
        ];
        $hariIni = $dayMap[$english] ?? $english;
        $awalMinggu = $now->copy()->startOfWeek()->toDateString();

        // Cari jadwal untuk minggu ini
        $jadwal = JadwalKerja::where('hari', $hariIni)
            ->where('berlaku_mulai', $awalMinggu)
            ->first();

        // Jika belum ada jadwal, generate default
        if (!$jadwal) {
            \App\Services\JadwalService::generateDefaultSchedule($awalMinggu);
            $jadwal = JadwalKerja::where('hari', $hariIni)
                ->where('berlaku_mulai', $awalMinggu)
                ->first();

            // Penanganan error ekstra
            if (!$jadwal) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal memuat jadwal kerja. Silakan coba lagi.',
                ], 500);
            }
        }

        // Cek apakah hari ini libur
        if ($jadwal->libur) {
            return response()->json([
                'status' => 'error',
                'message' => 'Hari ini adalah hari libur' . ($jadwal->keterangan ? ': ' . $jadwal->keterangan : '.'),
            ], 400);
        }

        // Pastikan jam_masuk tidak null
        if (!$jadwal->jam_masuk) {
            return response()->json([
                'status' => 'error',
                'message' => 'Jam masuk tidak diatur untuk hari ini.',
            ], 400);
        }

        // Hitung batas toleransi (jam_masuk + toleransi_terlambat)
        $jamMasuk = Carbon::parse($jadwal->jam_masuk);
        $toleransi = Carbon::parse($jadwal->toleransi_terlambat);
        $menitToleransi = ($toleransi->hour * 60) + $toleransi->minute;
        $batasToleransi = $jamMasuk->copy()->addMinutes($menitToleransi);

        // Tentukan status
        $status = $now->gt($batasToleransi) ? 'terlambat' : 'hadir';

        // Tandai QR sebagai digunakan
        $qrcode->update(['used_at' => $now]);

        // Simpan absen
        $absensi = Absensi::create([
            'user_id' => $user->id,
            'status' => $status,
            'status_absen' => 'masuk',
            'waktu_masuk' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'qrcode_masuk_id' => $qrcode->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Absen masuk berhasil dicatat.',
            'data' => $absensi,
        ], 201);
    }

    // Absen Hadir (Keluar) (Pegawai)
    public function absenHadirKeluar(Request $request)
    {
        $request->validate([
            'qrcode_token' => 'required|string',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
        ]);

        $user = $request->user();
        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();

        // Cari absen hari ini
        $absenHariIni = Absensi::where('user_id', $user->id)
            ->whereDate('created_at', $today)
            ->first();

        // Pastikan sudah absen masuk hari ini
        if (!$absenHariIni) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda belum melakukan absen masuk hari ini.',
            ], 400);
        }

        // Pastikan belum absen keluar
        if ($absenHariIni->waktu_keluar) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda sudah melakukan absen keluar hari ini.',
            ], 400);
        }

        // Validasi QR Code
        $qrcode = QrCode::where('token', $request->qrcode_token)
            ->where('expired_at', '>', $now)
            ->first();

        if (!$qrcode) {
            return response()->json([
                'status' => 'error',
                'message' => 'QR Code tidak valid atau sudah kadaluarsa.',
            ], 400);
        }

        // Tandai QR sebagai digunakan
        $qrcode->update(['used_at' => $now]);

        // Update absen menjadi keluar
        $absenHariIni->update([
            'status_absen' => 'keluar',
            'waktu_keluar' => $now,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'qrcode_keluar_id' => $qrcode->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Absen keluar berhasil dicatat.',
            'data' => $absenHariIni,
        ], 200);
    }

    // Absen Izin/Sakit (Pegawai)
    public function absenIzinSakit(Request $request)
    {
        $request->validate([
            'status' => 'required|in:izin,sakit',
            'keterangan' => 'required|string',
            'dokumen' => 'nullable|file|max:2048|mimetypes:image/jpeg,image/png,application/pdf'
        ]);

        $user = $request->user();
        $today = now()->timezone('Asia/Jakarta')->toDateString();

        // Cek absen hari ini
        if (Absensi::where('user_id', $user->id)->whereDate('created_at', $today)->exists()) {
            return response()->json(['message' => 'Anda sudah melakukan absensi hari ini'], 400);
        }

        $dokumenName = null;
        if ($request->hasFile('dokumen')) {
            $dokumenName = $request->file('dokumen')->store('dokumen_absensi', 'public');
            // Simpan path relatif tanpa 'public/'
            $dokumenName = str_replace('public/', '', $dokumenName);
        }

        $absensi = Absensi::create([
            'user_id' => $user->id,
            'status' => $request->status,
            'status_absen' => 'tidak masuk',
            'keterangan' => $request->keterangan,
            'dokumen' => $dokumenName,
            // waktu_masuk & waktu_keluar otomatis null
        ]);

        return response()->json([
            'message' => 'Absen ' . ucfirst($request->status) . ' berhasil dikirim',
            'data' => $absensi,
        ], 201);
    }

    // Detail Absensi (Admin)
    public function detailAbsensi($id)
    {
        //findOrFail() otomatis kirim 404 jika tidak ditemukan → tidak perlu if() lagi
        $absensi = Absensi::with(['user', 'qrcodeMasuk', 'qrcodeKeluar'])->findOrFail($id);

        // Hitung durasi kerja
        $durasiKerja = $absensi->durasi_kerja;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $absensi->id,
                'pegawai' => [
                    'id' => $absensi->user->id ?? null,
                    'nama' => $absensi->user->nama ?? null,
                    'email' => $absensi->user->email ?? null,
                    'nip' => $absensi->user->nip ?? null,
                    'role' => $absensi->user->role ?? null,
                ],
                'status' => $absensi->status,
                'status_absen' => $absensi->status_absen,
                'waktu_masuk' => $absensi->waktu_masuk,
                'waktu_keluar' => $absensi->waktu_keluar,
                'durasi_kerja' => $durasiKerja,
                'latitude' => $absensi->latitude,
                'longitude' => $absensi->longitude,
                'keterangan' => $absensi->keterangan,
                'dokumen' => $absensi->dokumen ? url('storage/dokumen_absensi/' . $absensi->dokumen) : null,
                'qrcode_masuk' => $absensi->qrcodeMasuk ? [
                    'id' => $absensi->qrcodeMasuk->id,
                    'token' => $absensi->qrcodeMasuk->token,
                    'expired_at' => $absensi->qrcodeMasuk->expired_at,
                ] : null,
                'qrcode_keluar' => $absensi->qrcodeKeluar ? [
                    'id' => $absensi->qrcodeKeluar->id,
                    'token' => $absensi->qrcodeKeluar->token,
                    'expired_at' => $absensi->qrcodeKeluar->expired_at,
                ] : null,
                'created_at' => $absensi->created_at,
                'updated_at' => $absensi->updated_at,
            ]
        ]);
    }

    // Riwayat Absensi Mingguan (Pegawai)
    public function riwayatMingguan(Request $request)
    {
        $user = $request->user();
        $startOfWeek = Carbon::now('Asia/Jakarta')->startOfWeek();
        $endOfWeek = Carbon::now('Asia/Jakarta')->endOfWeek();

        $riwayat = Absensi::where('user_id', $user->id)
            ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'message' => 'Riwayat absensi minggu ini',
            'data' => $riwayat,
        ]);
    }

    // Riwayat Absensi Semua (Pegawai)
    public function riwayatSemua(Request $request)
    {
        $user = $request->user();

        $riwayat = Absensi::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'message' => 'Riwayat semua absensi',
            'total' => $riwayat->count(),
            'data' => $riwayat,
        ]);
    }

    // Export ke Excel
    public function exportAbsensiExcel(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }
        return Excel::download(new AbsensiExport($request->all()), 'absensi-' . now()->format('Y-m-d') . '.xlsx');
    }

    // Export ke PDF
    public function exportAbsensiPdf(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }
        $query = Absensi::with('user');

        // Terapkan filter yang sama seperti di index()
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('nama', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('nip', 'like', "%$search%");
            });
        }

        if ($request->filled('status_absen')) {
            $query->where('status_absen', $request->status_absen);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('tanggal')) {
            $query->whereDate('waktu_masuk', $request->tanggal);
        }

        if ($request->filled('tanggal_awal') && $request->filled('tanggal_akhir')) {
            $query->whereBetween('waktu_masuk', [$request->tanggal_awal, $request->tanggal_akhir]);
        }

        $absensi = $query->orderBy('waktu_masuk', 'desc')->get()->map(function ($absen) {
            if ($absen->waktu_masuk && $absen->waktu_keluar) {
                $masuk = Carbon::parse($absen->waktu_masuk);
                $keluar = Carbon::parse($absen->waktu_keluar);
                $absen->durasi_kerja = $keluar->diff($masuk)->format('%h jam %i menit');
            } else {
                $absen->durasi_kerja = '-';
            }
            return $absen;
        });

        $pdf = Pdf::loadView('exports.absensi-pdf', compact('absensi'));
        return $pdf->download('absensi-' . now()->format('Y-m-d') . '.pdf');
    }
}
