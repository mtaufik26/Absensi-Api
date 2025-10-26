<?php

namespace App\Http\Controllers;

use App\Models\JadwalKerja;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

class JadwalKerjaController extends Controller
{
    /**
     * [ADMIN] Tampilkan jadwal untuk minggu tertentu.
     * Query: ?tanggal=2025-05-01 (opsional, default minggu ini)
     */
    public function index(Request $request)
    {
        $tanggal = $request->input('tanggal', now()->toDateString());
        $awalMinggu = Carbon::parse($tanggal)->startOfWeek()->toDateString();
        $hariIni = now()->toDateString();

        // Ambil jadwal berdasarkan berlaku_mulai
        $jadwal = JadwalKerja::where('berlaku_mulai', $awalMinggu)->get();

        // Cek apakah jadwal ini sudah kadaluarsa
        $masihBerlaku = true;
        if ($jadwal->isNotEmpty()) {
            $sampai = $jadwal->first()->berlaku_sampai;
            if ($sampai && Carbon::parse($sampai)->lt($hariIni)) {
                $masihBerlaku = false;
            }
        }

        // Jika tidak ada atau sudah kadaluarsa → generate ulang
        if ($jadwal->isEmpty() || !$masihBerlaku) {
            \App\Services\JadwalService::generateDefaultSchedule($awalMinggu);
            $jadwal = JadwalKerja::where('berlaku_mulai', $awalMinggu)
                ->orderByRaw("
                    CASE hari
                        WHEN 'senin' THEN 1
                        WHEN 'selasa' THEN 2
                        WHEN 'rabu' THEN 3
                        WHEN 'kamis' THEN 4
                        WHEN 'jumat' THEN 5
                        WHEN 'sabtu' THEN 6
                        WHEN 'minggu' THEN 7
                    END
                ")
                ->get();
        } else {
            // Urutkan tetap berdasarkan hari
            $jadwal = $jadwal->sortBy(function ($item) {
                $urutan = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, 'sabtu' => 6, 'minggu' => 7];
                return $urutan[$item->hari] ?? 99;
            })->values();
        }

        $berlakuSampai = $jadwal->isNotEmpty() ? $jadwal->first()->berlaku_sampai : Carbon::parse($awalMinggu)->endOfWeek()->toDateString();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal minggu ini berhasil diambil',
            'data' => [
                'berlaku_mulai' => $awalMinggu,
                'berlaku_sampai' => $berlakuSampai,
                'rentang_minggu' => $this->getRentangMinggu($awalMinggu),
                'hari' => $jadwal->map(function ($item) {
                    return $this->formatJadwal($item);
                })
            ]
        ]);
    }

    /**
     * [PEGAWAI] Hanya lihat jadwal minggu ini (tanpa akses edit)
     */
    public function jadwalPegawai(Request $request)
    {
        $now = now();
        $awalMinggu = $now->startOfWeek()->toDateString();
        $hariIni = $now->toDateString();

        $jadwal = JadwalKerja::where('berlaku_mulai', $awalMinggu)->get();

        // Cek masa berlaku
        $masihBerlaku = true;
        if ($jadwal->isNotEmpty()) {
            $sampai = $jadwal->first()->berlaku_sampai;
            if ($sampai && Carbon::parse($sampai)->lt($hariIni)) {
                $masihBerlaku = false;
            }
        }

        if ($jadwal->isEmpty() || !$masihBerlaku) {
            \App\Services\JadwalService::generateDefaultSchedule($awalMinggu);
            $jadwal = JadwalKerja::where('berlaku_mulai', $awalMinggu)->get();
        } else {
            $jadwal = $jadwal->sortBy(function ($item) {
                $urutan = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, 'sabtu' => 6, 'minggu' => 7];
                return $urutan[$item->hari] ?? 99;
            })->values();
        }

        // Filter hanya hari ini dan ke depan
        $namaHariIni = strtolower($now->englishDayOfWeek);
        $urutanHari = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $indexHariIni = array_search($namaHariIni, $urutanHari);

        $jadwalDisaring = $jadwal->filter(function ($item) use ($urutanHari, $indexHariIni) {
            $indexItem = array_search($item->hari, $urutanHari);
            return $indexItem !== false && $indexItem >= $indexHariIni;
        });

        $berlakuSampai = $jadwal->isNotEmpty() ? $jadwal->first()->berlaku_sampai : Carbon::parse($awalMinggu)->endOfWeek()->toDateString();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal kerja minggu ini',
            'data' => [
                'berlaku_mulai' => $awalMinggu,
                'berlaku_sampai' => $berlakuSampai,
                'rentang_minggu' => $this->getRentangMinggu($awalMinggu),
                'hari_ini' => $namaHariIni,
                'jadwal' => $jadwalDisaring->map(function ($item) {
                    return $this->formatJadwal($item);
                })
            ]
        ]);
    }

    /**
     * [ADMIN] Simpan/update jadwal mingguan
     */
    public function updateMingguan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'berlaku_mulai' => 'required|date',
            'berlaku_sampai' => 'required|date|after_or_equal:berlaku_mulai',
            'hari' => 'required|array|min:7',
            'hari.*.hari' => 'required|string|in:senin,selasa,rabu,kamis,jumat,sabtu,minggu',
            'hari.*.jam_masuk' => 'nullable|date_format:H:i',
            'hari.*.jam_pulang' => 'nullable|date_format:H:i',
            'hari.*.toleransi_terlambat' => 'required|date_format:H:i',
            'hari.*.libur' => 'required|boolean',
            'hari.*.keterangan' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $berlakuMulai = Carbon::parse($request->berlaku_mulai)->toDateString();
        $berlakuSampai = Carbon::parse($request->berlaku_sampai)->toDateString();

        foreach ($request->hari as $dataHari) {
            JadwalKerja::updateOrCreate(
                ['hari' => $dataHari['hari'], 'berlaku_mulai' => $berlakuMulai],
                [
                    'jam_masuk' => $dataHari['jam_masuk'],
                    'jam_pulang' => $dataHari['jam_pulang'],
                    'toleransi_terlambat' => $dataHari['toleransi_terlambat'],
                    'libur' => $dataHari['libur'],
                    'keterangan' => $dataHari['keterangan'] ?? null,
                    'berlaku_sampai' => $berlakuSampai,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Jadwal kerja berhasil diperbarui.',
            'berlaku_mulai' => $berlakuMulai,
            'berlaku_sampai' => $berlakuSampai,
        ]);
    }

    /**
     * [ADMIN] Override jadwal untuk satu hari tertentu (tanpa mengganggu jadwal mingguan)
     */
    public function updateHarian(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'hari' => 'required|string|in:senin,selasa,rabu,kamis,jumat,sabtu,minggu',
            'jam_masuk' => 'nullable|date_format:H:i',
            'jam_pulang' => 'nullable|date_format:H:i',
            'toleransi_terlambat' => 'required|date_format:H:i',
            'libur' => 'required|boolean',
            'keterangan' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Cari jadwal berdasarkan hari
        $jadwal = JadwalKerja::where('hari', strtolower($request->hari))->first();

        if (!$jadwal) {
            return response()->json([
                'success' => false,
                'message' => 'Hari tidak ditemukan. Tidak dapat menambah hari baru.',
            ], 404);
        }

        // Update data yang ditemukan
        $jadwal->update([
            'jam_masuk' => $request->jam_masuk,
            'jam_pulang' => $request->jam_pulang,
            'toleransi_terlambat' => $request->toleransi_terlambat,
            'libur' => $request->libur,
            'keterangan' => $request->keterangan,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal harian berhasil diperbarui.',
            'data' => $jadwal,
        ]);
    }

    /**
     * === HELPER METHODS ===
     */
    private function formatJadwal($item)
    {
        return [
            'hari' => $item->hari,
            'jam_masuk' => $item->jam_masuk,
            'jam_pulang' => $item->jam_pulang,
            'toleransi_terlambat' => $item->toleransi_terlambat,
            'libur' => (bool) $item->libur,
            'keterangan' => $item->keterangan,
            'berlaku_mulai' => $item->berlaku_mulai,
            'berlaku_sampai' => $item->berlaku_sampai,
        ];
    }

    private function getRentangMinggu($awalMinggu)
    {
        $start = Carbon::parse($awalMinggu);
        $end = $start->copy()->endOfWeek();
        return $start->format('d M Y') . ' - ' . $end->format('d M Y');
    }
}
