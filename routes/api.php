    <?php

    use Illuminate\Support\Facades\Route;
    use App\Http\Controllers\AuthController;
    use App\Http\Controllers\AbsensiController;
    use App\Http\Controllers\QrCodeController;
    use App\Http\Controllers\JadwalKerjaController;
    use App\Http\Controllers\DashboardController;

    // === ROUTES UMUM (TIDAK PERLU LOGIN) ===
    Route::post('/register', [AuthController::class, 'registerPegawai']);
    Route::post('/login/admin', [AuthController::class, 'adminLogin']);
    Route::post('/login/pegawai', [AuthController::class, 'pegawaiLogin']);

    // === ROUTES YANG MEMERLUKAN AUTENTIKASI ===
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Ganti password saat SUDAH LOGIN (opsional, tapi direkomendasikan)
        Route::post('/request-password-change', [AuthController::class, 'requestPasswordChange']);

        // Pegawai routes
        Route::middleware(['role:pegawai'])->group(function () {
            // Dashboard
            Route::get('/home', [DashboardController::class, 'pegawaiDashboard']);

            // Profil & NIP
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::post('/generate-nip', [AuthController::class, 'generateNIP']);

            // Absensi
            Route::post('/absen/hadir/masuk', [AbsensiController::class, 'absenHadirMasuk'])->middleware('throttle:5,1');
            Route::post('/absen/hadir/keluar', [AbsensiController::class, 'absenHadirKeluar'])->middleware('throttle:5,1');
            Route::post('/absen/izin-sakit', [AbsensiController::class, 'absenIzinSakit'])->middleware('throttle:3,1');

            // Riwayat Absensi
            Route::get('/absen/riwayat/mingguan', [AbsensiController::class, 'riwayatMingguan']);
            Route::get('/absen/riwayat', [AbsensiController::class, 'riwayatSemua']);

            // Manajemen Jadwal Kerja
            Route::get('/jadwal', [JadwalKerjaController::class, 'jadwalPegawai']);
        });

        // Admin routes
        Route::middleware(['role:admin'])->group(function () {
            // Dashboard
            Route::get('/dashboard', [DashboardController::class, 'adminDashboard']);
            Route::get('/dashboard/qr-code', [DashboardController::class, 'getActiveQrCode']);
            Route::post('/alerts/{id}/read', [DashboardController::class, 'markAlertAsRead']);
            Route::get('/alerts', [DashboardController::class, 'getAlerts']);

            // QR Code
            Route::get('/generate-qr', [QrCodeController::class, 'generateQrToken']);

            // Manajemen Absensi
            Route::get('/absensi', [AbsensiController::class, 'index']);
            Route::get('/absensi/{id}', [AbsensiController::class, 'detailAbsensi']);
            Route::get('/absensi/export/excel', [AbsensiController::class, 'exportAbsensiExcel']);
            Route::get('/absensi/export/pdf', [AbsensiController::class, 'exportAbsensiPdf']);

            // Jadwal Kerja
            Route::get('/jadwal-kerja', [JadwalKerjaController::class, 'index']);
            Route::post('/update/jadwal/harian', [JadwalKerjaController::class, 'updateHarian']);
            Route::put('/update/jadwal-kerja', [JadwalKerjaController::class, 'updateMingguan']);

            // Manajemen Pengguna
            Route::get('/users', [AuthController::class, 'index']);
            Route::get('/users/{id}', [AuthController::class, 'detailPegawai']);
            Route::patch('/users/{id}/toggle-status', [AuthController::class, 'toggleStatusPegawai']);
            Route::get('/users/export/excel', [AuthController::class, 'exportUserExcel']);
            Route::get('/users/export/pdf', [AuthController::class, 'exportUserPdf']);
        });
    });
