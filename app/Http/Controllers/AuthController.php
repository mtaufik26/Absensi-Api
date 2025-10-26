<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\PasswordReset;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use App\Mail\ResetPasswordMail;
use App\Mail\PasswordChangedNotification;
use Illuminate\Support\Facades\DB;
use App\Exports\UserExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\JadwalKerja;


class AuthController extends Controller
{
    // Index User (Admin)
    public function index(Request $request)
    {
        $query = User::query();

        // Filter tetap sama
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'LIKE', "%$search%")
                  ->orWhere('email', 'LIKE', "%$search%")
                  ->orWhere('nip', 'LIKE', "%$search%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('is_active')) {
            $isActive = $request->is_active === 'true' || $request->is_active === '1';
            $query->where('is_active', $isActive);
        }

        if ($request->filled('jenis_kelamin')) {
            $query->where('jenis_kelamin', $request->jenis_kelamin);
        }

        if ($request->filled('tanggal_awal') && $request->filled('tanggal_akhir')) {
            $awal = Carbon::parse($request->tanggal_awal)->startOfDay();
            $akhir = Carbon::parse($request->tanggal_akhir)->endOfDay();
            $query->whereBetween('tanggal_lahir', [$awal, $akhir]);
        }

        // Load absensi untuk hitung durasi
        $users = $query->with('absensis')->get();

        $usersWithDurasi = $users->map(function ($user) {
            $totalMenit = 0;

            foreach ($user->absensis as $absen) {
                if ($absen->waktu_masuk && $absen->waktu_keluar) {
                    $tanggalAbsen = \Carbon\Carbon::parse($absen->waktu_masuk)->toDateString();
                    $durasiMenit = $this->hitungDurasiHarian(
                        $tanggalAbsen,
                        $absen->waktu_masuk,
                        $absen->waktu_keluar,
                        $absen->status_absen
                    );
                    $totalMenit += $durasiMenit;
                }
            }

            $jam = floor($totalMenit / 60);
            $menit = $totalMenit % 60;
            $durasiTotal = sprintf("%d jam %d menit", $jam, $menit);

            return [
                'id' => $user->id,
                'nama' => $user->nama,
                'email' => $user->email,
                'nip' => $user->nip,
                'role' => $user->role,
                'nomor_hp' => $user->nomor_hp,
                'alamat' => $user->alamat,
                'jenis_kelamin' => $user->jenis_kelamin,
                'tanggal_lahir' => $user->tanggal_lahir,
                'is_active' => $user->is_active,
                'jumlah_absen' => $user->absensis->count(),
                'total_durasi_kerja' => $durasiTotal,
                'foto' => $user->foto ? url('storage/foto_pegawai/' . $user->foto) : null,
                'created_at' => $user->created_at,
            ];
        });

        return response()->json([
            'success' => true,
            'total' => $users->count(),
            'data' => $usersWithDurasi,
        ]);
    }

    // Register (Pegawai)
    public function registerPegawai(Request $request)
    {
        $request->validate([
            'nama' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        // Handle foto profil (opsional)
        $fotoFilename = null;
        if ($request->hasFile('foto')) {
            $file = $request->file('foto');
            $fotoFilename = time() . '_' . $file->getClientOriginalName();
            $file->storeAs('public/foto_pegawai', $fotoFilename);
        }

        // Buat user pegawai
        $user = User::create([
            'nama' => $request->nama,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'pegawai',
            'foto' => $fotoFilename,
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Registrasi pegawai berhasil',
            'user' => $user,
        ], 201);
    }

    // Login (Admin)
    public function adminLogin(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
        ]);

        // Cari user berdasarkan email ATAU nama — TANPA filter role dulu
        $user = User::where('email', $request->username)
                    ->orWhere('nama', $request->username)
                    ->first();

        // Kasus 1: User tidak ditemukan sama sekali
        if (!$user) {
            throw ValidationException::withMessages([
                'username' => ['Email/nama atau password salah.'],
            ]);
        }

        // Kasus 2: Password salah
        if (!Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Email/nama atau password salah.'],
            ]);
        }

        // Kasus 3: User ditemukan & password benar, TAPI bukan admin
        if ($user->role !== 'admin') {
            throw ValidationException::withMessages([
                'username' => ['Akun ini tidak memiliki akses ke halaman admin.'],
            ]);
        }

        // Kasus 4 (opsional): Akun admin nonaktif
        if (isset($user->is_active) && !$user->is_active) {
            throw ValidationException::withMessages([
                'username' => ['Akun admin ini telah dinonaktifkan oleh sistem.'],
            ]);
        }

        // Sukses: hapus token lama & buat baru
        $user->tokens()->delete();
        $token = $user->createToken('admin_token')->plainTextToken;

        return response()->json([
            'message' => 'Login admin berhasil',
            'user' => $user,
            'token' => $token,
        ]);
    }

    // Login (Pegawai)
    public function pegawaiLogin(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
            'device_id' => 'nullable|string',
        ]);

        $user = User::where(function ($query) use ($request) {
                    $query->where('email', $request->username)
                        ->orWhere('nama', $request->username);
                })
                ->where('role', 'pegawai')
                ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Nama/email atau password salah.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'username' => ['Akun Anda telah dinonaktifkan oleh admin.'],
            ]);
        }

        // === SIMPAN NOTIFIKASI JIKA ADA SESI LAMA ===
        // Cek apakah user sudah punya token aktif (artinya sedang login di perangkat lain)
        if ($user->tokens()->count() > 0) {
            \App\Models\SystemAlert::create([
                'type' => 'login_baru',
                'message' => "Akun Anda login di perangkat baru pada " . now('Asia/Jakarta')->format('d M Y H:i'),
                'user_id' => $user->id,
            ]);
        }

        // Update device_id jika dikirim
        if ($request->filled('device_id')) {
            $user->update(['device_id' => $request->device_id]);
        }

        // Hapus semua token lama → hanya izinkan 1 sesi aktif
        $user->tokens()->delete();

        $token = $user->createToken('pegawai_token')->plainTextToken;

        return response()->json([
            'message' => 'Login pegawai berhasil',
            'user' => $user,
            'token' => $token,
        ]);
    }

    // Toggle Status Aktif/Nonaktif Pegawai (Admin)
    public function toggleStatusPegawai($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'message' => 'Pegawai tidak ditemukan.'
            ], 404);
        }

        if ($user->role !== 'pegawai') {
            return response()->json([
                'message' => 'Hanya pegawai yang dapat diubah statusnya.'
            ], 403);
        }

        // Ubah status aktif → nonaktif, atau sebaliknya
        $user->is_active = !$user->is_active;
        $user->save();

        // Jika dinonaktifkan, hapus semua token login yang masih aktif
        if (!$user->is_active) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => $user->is_active
                ? 'Pegawai berhasil diaktifkan kembali.'
                : 'Pegawai berhasil dinonaktifkan.',
            'user' => $user
        ]);
    }

    // Detail Pegawai (Admin)
    public function detailPegawai($id)
    {
        $user = \App\Models\User::with('absensis')->find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Data pegawai tidak ditemukan.'
            ], 404);
        }

        $now = now();
        $awalMingguIni = $now->copy()->startOfWeek();
        $akhirMingguIni = $now->copy()->endOfWeek();
        $awalBulanIni = $now->copy()->startOfMonth();
        $akhirBulanIni = $now->copy()->endOfMonth();

        $totalMenitSemua = 0;
        $totalMenitMingguan = 0;
        $totalMenitBulanan = 0;

        foreach ($user->absensis as $absen) {
            if (!$absen->waktu_masuk || !$absen->waktu_keluar) {
                continue;
            }

            $tanggalAbsen = \Carbon\Carbon::parse($absen->waktu_masuk)->toDateString();
            $durasiMenit = $this->hitungDurasiHarian(
                $tanggalAbsen,
                $absen->waktu_masuk,
                $absen->waktu_keluar,
                $absen->status_absen // ← status penting!
            );

            $totalMenitSemua += $durasiMenit;

            if (\Carbon\Carbon::parse($tanggalAbsen)->between($awalMingguIni, $akhirMingguIni)) {
                $totalMenitMingguan += $durasiMenit;
            }

            if (\Carbon\Carbon::parse($tanggalAbsen)->between($awalBulanIni, $akhirBulanIni)) {
                $totalMenitBulanan += $durasiMenit;
            }
        }

        $formatDurasi = function ($menit) {
            $jam = floor($menit / 60);
            $menitSisa = $menit % 60;
            return sprintf("%d jam %d menit", $jam, $menitSisa);
        };

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'nama' => $user->nama,
                'email' => $user->email,
                'nip' => $user->nip,
                'role' => $user->role,
                'foto' => $user->foto ? url('storage/foto_pegawai/' . $user->foto) : null,
                'nomor_hp' => $user->nomor_hp,
                'alamat' => $user->alamat,
                'tanggal_lahir' => $user->tanggal_lahir,
                'jenis_kelamin' => $user->jenis_kelamin,
                'is_active' => $user->is_active,
                'total_durasi_kerja' => $formatDurasi($totalMenitSemua),
                'total_durasi_kerja_mingguan' => $formatDurasi($totalMenitMingguan),
                'total_durasi_kerja_bulanan' => $formatDurasi($totalMenitBulanan),
                'absensi' => $user->absensis->map(function ($absen) {
                    return [
                        'id' => $absen->id,
                        'status' => $absen->status,
                        'status_absen' => $absen->status_absen,
                        'waktu_masuk' => $absen->waktu_masuk,
                        'waktu_keluar' => $absen->waktu_keluar,
                        'keterangan' => $absen->keterangan,
                        'dokumen' => $absen->dokumen ? url('storage/dokumen_absensi/' . $absen->dokumen) : null,
                    ];
                }),
            ],
        ]);
    }

    // Update Profil Pegawai (via Mobile)
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        // Validasi input
        $request->validate([
            'nama' => 'nullable|string|max:255',
            'email' => ['nullable','email',Rule::unique('users')->ignore($user->id),],
            'password' => 'nullable|string|min:6|confirmed',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'nomor_hp' => 'nullable|string|max:20',
            'alamat' => 'nullable|string',
            'tanggal_lahir' => 'nullable|date',
            'jenis_kelamin' => 'nullable|in:laki-laki,perempuan',
        ]);

        // Update field dasar
        $user->nama = $request->nama ?? $user->nama;
        $user->email = $request->email ?? $user->email;
        $user->nomor_hp = $request->nomor_hp ?? $user->nomor_hp;
        $user->alamat = $request->alamat ?? $user->alamat;
        $user->tanggal_lahir = $request->tanggal_lahir ?? $user->tanggal_lahir;
        $user->jenis_kelamin = $request->jenis_kelamin ?? $user->jenis_kelamin;

        // Update password jika diisi
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);

            Mail::to($user->email)->send(new \App\Mail\PasswordChangedNotification($user, now('Asia/Jakarta')));
        }

        // Update foto profil
        if ($request->hasFile('foto')) {
            // Hapus foto lama
            if ($user->foto && Storage::exists('public/foto_pegawai/' . $user->foto)) {
                Storage::delete('public/foto_pegawai/' . $user->foto);
            }

            // Simpan foto baru
            $file = $request->file('foto');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->storeAs('public/foto_pegawai', $filename);
            $user->foto = $filename;
        }

        $user->save();

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'user' => $user,
        ]);
    }

    // Generate NIP berdasarkan tanggal lahir, jenis kelamin, dan ID user
    public function generateNIP(Request $request)
    {
        $user = $request->user();
        if ($user->role !== 'pegawai') {
            return response()->json([
                'message' => 'Hanya pegawai yang dapat membuat NIP.'
            ], 403);
        }
        // Cek apakah tanggal lahir dan jenis kelamin sudah diisi
        if (!$user->tanggal_lahir || !$user->jenis_kelamin) {
            return response()->json([
                'message' => 'Profil belum lengkap. Harap isi tanggal lahir dan jenis kelamin terlebih dahulu.'
            ], 400);
        }

        // Ambil bagian tanggal lahir
        $dob = \Carbon\Carbon::parse($user->tanggal_lahir);
        $dobPart = $dob->format('dmy'); // format ddmmyy, misal 08-06-2000 -> 080600

        // Ambil bagian jenis kelamin
        $genderPart = $user->jenis_kelamin === 'laki-laki' ? '1' : '2';

        // Ambil nomor masuk dari ID user, bikin 3 digit dengan leading zero
        $idPart = str_pad($user->id, 3, '0', STR_PAD_LEFT);

        // Gabungkan menjadi NIP
        $nip = $dobPart . $genderPart . $idPart;

        // Simpan ke user
        $user->nip = $nip;
        $user->save();

        return response()->json([
            'message' => 'NIP berhasil dibuat',
            'nip' => $nip,
        ]);
    }

    // === ALUR LUPA PASSWORD (TANPA LOGIN) ===
    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        // Hapus OTP kadaluarsa
        DB::table('password_resets')
            ->where('created_at', '<', Carbon::now('Asia/Jakarta')->subMinutes(5))
            ->delete();

        $email = $request->email;
        $token = $this->generateUniqueOtp();

        // HAPUS DULU, LALU INSERT BARU
        DB::table('password_resets')->where('email', $email)->delete();
        DB::table('password_resets')->insert([
            'email' => $email,
            'token' => $token,
            'created_at' => Carbon::now('Asia/Jakarta')
        ]);

        Mail::to($email)->send(new ResetPasswordMail($token));
        session(['password_reset_email' => $email]);

        return response()->json(['message' => 'Kode reset password (6 digit) telah dikirim ke email Anda.']);
    }

    // === ALUR GANTI PASSWORD (SETELAH LOGIN) ===
    public function requestPasswordChange(Request $request)
    {
        $user = $request->user();
        $email = $user->email;

        DB::table('password_resets')
            ->where('created_at', '<', Carbon::now('Asia/Jakarta')->subMinutes(5))
            ->delete();

        $token = $this->generateUniqueOtp();

        // HAPUS DULU, LALU INSERT BARU
        DB::table('password_resets')->where('email', $email)->delete();
        DB::table('password_resets')->insert([
            'email' => $email,
            'token' => $token,
            'created_at' => Carbon::now('Asia/Jakarta')
        ]);

        Mail::to($email)->send(new ResetPasswordMail($token));
        return response()->json(['message' => 'Kode verifikasi telah dikirim ke email Anda.']);
    }

    // === ALUR LUPA PASSWORD (TANPA LOGIN) ===
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|digits:6',
        ]);

        // Hapus OTP kadaluarsa
        DB::table('password_resets')
            ->where('created_at', '<', Carbon::now('Asia/Jakarta')->subMinutes(5))
            ->delete();

        $record = DB::table('password_resets')
            ->where('email', $request->email)
            ->where('token', $request->token)
            ->first();

        if (!$record) {
            return response()->json(['message' => 'Kode tidak valid atau telah kedaluwarsa.'], 400);
        }

        // Tidak perlu cek waktu lagi, karena sudah dihapus di atas
        session(['otp_verified_email' => $request->email]);
        return response()->json(['message' => 'Kode valid. Silakan atur password baru.']);
    }

    // === BERSAMA: KIRIM ULANG KODE OTP ===
    public function resendOtp(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        DB::table('password_resets')
            ->where('created_at', '<', Carbon::now('Asia/Jakarta')->subMinutes(5))
            ->delete();

        $email = $request->email;
        $token = $this->generateUniqueOtp();

        // HAPUS DULU, LALU INSERT BARU
        DB::table('password_resets')->where('email', $email)->delete();
        DB::table('password_resets')->insert([
            'email' => $email,
            'token' => $token,
            'created_at' => Carbon::now('Asia/Jakarta')
        ]);

        Mail::to($email)->send(new ResetPasswordMail($token));
        return response()->json(['message' => 'Kode baru telah dikirim ke email Anda.']);
    }

    // === BERSAMA: RESET PASSWORD AKHIR ===
    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:6|confirmed',
        ]);

        $email = session('otp_verified_email');

        if (!$email) {
            return response()->json([
                'message' => 'Akses ditolak. Verifikasi OTP terlebih dahulu.'
            ], 403);
        }

        $user = User::where('email', $email)->firstOrFail();

        // Hapus semua sesi lama → pastikan logout total
        $user->tokens()->delete();

        // Update password
        $user->password = Hash::make($request->password);
        $user->password_changed_at = now('Asia/Jakarta');
        $user->save();

        // Kirim notifikasi ke user
        Mail::to($user->email)->send(new PasswordChangedNotification($user, now('Asia/Jakarta')));

        // Simpan alert di dashboard
        \App\Models\SystemAlert::create([
            'type' => 'password_diubah',
            'message' => "Password akun Anda diubah pada " . now('Asia/Jakarta')->format('d M Y H:i') . " (melalui reset password).",
            'user_id' => $user->id,
        ]);

        // Bersihkan data OTP
        DB::table('password_resets')->where('email', $email)->delete();
        session()->forget(['otp_verified_email', 'password_reset_email']);

        return response()->json([
            'message' => 'Password berhasil direset. Silakan login.'
        ]);
    }

    // Logout
    public function logout(Request $request)
    {
        // Hapus semua token milik user yang sedang login
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }

    // Info user login
    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    // Export ke Excel
    public function exportUserExcel(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }
        return Excel::download(new UserExport($request->all()), 'daftar-user-' . now()->format('Y-m-d') . '.xlsx');
    }

    // Export ke PDF
    public function exportUserPdf(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $query = User::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhere('nip', 'LIKE', "%$search%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('is_active')) {
            $isActive = $request->is_active === 'true' || $request->is_active === '1';
            $query->where('is_active', $isActive);
        }

        if ($request->filled('jenis_kelamin')) {
            $query->where('jenis_kelamin', $request->jenis_kelamin);
        }

        if ($request->filled('tanggal_awal') && $request->filled('tanggal_akhir')) {
            $awal = Carbon::parse($request->tanggal_awal)->startOfDay();
            $akhir = Carbon::parse($request->tanggal_akhir)->endOfDay();
            $query->whereBetween('tanggal_lahir', [$awal, $akhir]);
        }

        $users = $query->withCount('absensis')->get();

        $pdf = Pdf::loadView('exports.users-pdf', compact('users'));
        return $pdf->download('daftar-user-' . now()->format('Y-m-d') . '.pdf');
    }

    // Helper: Generate OTP unik 6 digit
    private function generateUniqueOtp()
    {
        do {
            $token = (string) mt_rand(100000, 999999);
            $exists = DB::table('password_resets')->where('token', $token)->exists();
        } while ($exists);
        return $token;
    }

    // Helper: Hitung durasi kerja harian berdasarkan jadwal
    private function hitungDurasiHarian($tanggalAbsen, $waktuMasuk, $waktuKeluar, $statusAbsen)
    {
        $hari = strtolower(\Carbon\Carbon::parse($tanggalAbsen)->englishDayOfWeek);
        $awalMinggu = \Carbon\Carbon::parse($tanggalAbsen)->startOfWeek()->toDateString();

        $jadwal = \App\Models\JadwalKerja::where('hari', $hari)
            ->where('berlaku_mulai', '<=', $tanggalAbsen)
            ->where(function ($q) use ($tanggalAbsen) {
                $q->whereNull('berlaku_sampai')
                  ->orWhere('berlaku_sampai', '>=', $tanggalAbsen);
            })
            ->first();

        // Jika libur atau tidak ada jadwal
        if (!$jadwal || $jadwal->libur) {
            return 0;
        }

        // Jika tidak ada jam kerja resmi
        if (!$jadwal->jam_masuk || !$jadwal->jam_pulang) {
            return 0;
        }

        $jamMasukResmi = \Carbon\Carbon::parse($tanggalAbsen . ' ' . $jadwal->jam_masuk);
        $jamPulangResmi = \Carbon\Carbon::parse($tanggalAbsen . ' ' . $jadwal->jam_pulang);

        $masukAktual = \Carbon\Carbon::parse($waktuMasuk);
        $keluarAktual = \Carbon\Carbon::parse($waktuKeluar);

        // === LOGIKA BERDASARKAN STATUS ===
        if ($statusAbsen === 'hadir') {
            // Hadir: hitung penuh sesuai jadwal
            $mulaiKerja = $jamMasukResmi;
            $selesaiKerja = $jamPulangResmi;
        } elseif ($statusAbsen === 'terlambat') {
            // Terlambat: mulai dari waktu masuk aktual, selesai maks jam resmi
            $mulaiKerja = $masukAktual;
            $selesaiKerja = $keluarAktual->lt($jamPulangResmi) ? $keluarAktual : $jamPulangResmi;
        } else {
            // Status lain (izin, sakit, dll) → 0 jam
            return 0;
        }

        // Validasi durasi
        if ($selesaiKerja->lt($mulaiKerja)) {
            return 0;
        }

        return $mulaiKerja->diffInMinutes($selesaiKerja);
    }
}
