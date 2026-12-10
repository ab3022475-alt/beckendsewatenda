<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TentController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\GoogleLoginCodeController;
use App\Http\Controllers\Api\MidtransNotificationController;
use App\Http\Controllers\Api\NotificationController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()]));
Route::middleware('auth:sanctum')->match(['put', 'patch'], '/user/profile', [AuthController::class, 'updateProfile']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/google/verification/verify', [GoogleLoginCodeController::class, 'verify'])
    ->middleware('throttle:10,1');
Route::post('/google/verification/resend', [GoogleLoginCodeController::class, 'resend'])
    ->middleware('throttle:5,1');
Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
    ->middleware('throttle:6,1');
Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
});

Route::get('/tents', [TentController::class, 'index']);
Route::get('/tents/{tent}', [TentController::class, 'show']);
// Route::post('/payments/midtrans/notification', MidtransNotificationController::class);
Route::match(['get', 'post'], '/payments/midtrans/notification', MidtransNotificationController::class);

Route::middleware(['auth:sanctum', 'verified', 'can:admin'])->group(function () {
    Route::apiResource('/admin/tents', TentController::class)->except(['index', 'show']);
    Route::get('/admin/bookings', [BookingController::class, 'index']);
    Route::patch('/admin/bookings/{booking}/status', [BookingController::class, 'updateStatus']);
});

Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/my', [BookingController::class, 'myBookings']);
    Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
});

Route::get('/clear-cache', function() {
    \Illuminate\Support\Facades\Artisan::call('config:clear');
    \Illuminate\Support\Facades\Artisan::call('cache:clear');
    \Illuminate\Support\Facades\Artisan::call('route:clear');
    return 'Cache cleared!';
});

Route::get('/debug-key', function() {
    $key = config('services.midtrans.server_key');
    return response()->json([
        'key_terbaca' => $key,
        'panjang_string' => strlen($key),
        'panjang_seharusnya' => strlen('SB-Mid-server-dYMpR8lULW2HCsimb0Cl7gab'),
        'apakah_sama' => $key === 'SB-Mid-server-dYMpR8lULW2HCsimb0Cl7gab'
    ]);
});
