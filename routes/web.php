    <?php

    use App\Http\Controllers\AuthController;
    use Illuminate\Support\Facades\Route;

    // routes/web.php
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1'); // max 3x per menit
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:5,1'); // max 5x per menit
    Route::post('/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:3,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
