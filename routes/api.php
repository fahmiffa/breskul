<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Home;
use Illuminate\Support\Facades\Route;

Route::post('/absensi-device', [ApiController::class, 'postAbsensiApiKey']);
Route::post('/webhook', [Home::class, 'midtransHook']);
Route::post('/saldo/transaksi', [ApiController::class, 'rfidRiwayatSaldo']);
Route::post('/push', [ApiController::class, 'push']);
Route::post('/state', [ApiController::class, 'state']);
Route::post('/cek', [ApiController::class, 'cek']);
Route::post('/hook', [ApiController::class, 'hook']);

Route::post('/status', function () {
    return response()->json([
        'status' => true,
        'message' => 'Mohon maaf, aplikasi sedang dalam perbaikan.\nSilahkan coba lagi secara berkala',
        'version' => '1.0.0+31'
    ], 200);
});

Route::post('/payment', [ApiController::class, 'paymentWebhook']);
Route::get('/saldo/rfid/{rfid}', [ApiController::class, 'getSaldoByRfid']);

Route::prefix('fire')->group(function () {
    Route::post('/refresh', [ApiController::class, 'refresh']);
    Route::post('/login', [ApiController::class, 'login']);
    Route::post('/fcm', [ApiController::class, 'fcm']);
    Route::post('/forget', [ApiController::class, 'forget']);
});

Route::middleware('jwt')->group(function () {
    Route::get('/topic', [ApiController::class, 'topic']);
    Route::get('/fitur', [ApiController::class, 'fitur']);
    Route::post('/pass', [ApiController::class, 'upass']);
    Route::post('/pay', [Home::class, 'midtransPay']);
    Route::get('/absensi', [ApiController::class, 'absensi']);
    Route::get('/absensi/config', [ApiController::class, 'getAbsensiConfig']);
    Route::post('/absensi/submit', [ApiController::class, 'submitAbsensi']);
    Route::get('/izin', [ApiController::class, 'izin']);
    Route::post('/izin/submit', [ApiController::class, 'submitIzin']);
    Route::post('/izin/cancel', [ApiController::class, 'cancelIzin']);
    Route::post('/scan-qr', [ApiController::class, 'scanQr']);
    Route::get('/data', [ApiController::class, 'data']);
    Route::get('/jadwal', [ApiController::class, 'jadwal']);
    Route::get('/ekstra', [ApiController::class, 'ekstra']);
    Route::post('/ekstra/daftar', [ApiController::class, 'daftarEkstra']);
    Route::get('/ekstrakurikuler', [ApiController::class, 'ekstrakurikuler']);
    Route::get('/bill', [ApiController::class, 'bill']);
    Route::post('/bill/generate', [ApiController::class, 'generateBillQris']);
    Route::post('/bill/pay-simulation', [ApiController::class, 'paySimulation']);
    Route::get('/pengumuman', [ApiController::class, 'pengumuman']);
    Route::get('/pengumuman/{id}', [ApiController::class, 'pengumuman']);
    Route::post('/upload-image', [ApiController::class, 'uploadImage']);
    Route::get('/face/master', [ApiController::class, 'getMasterFace']);
    Route::post('/face/register', [ApiController::class, 'registerMasterFace']);

    // Saldo & Riwayat API (Role 2 / Siswa)
    Route::get('/saldo', [ApiController::class, 'getSaldo']);
    Route::get('/saldo/riwayat', [ApiController::class, 'riwayatSaldo']);
    Route::get('/saldo/history', [ApiController::class, 'riwayatSaldo']);
    Route::get('/saldo/rfid/{rfid}', [ApiController::class, 'getSaldoByRfid']);
    Route::get('/saldo/{rfid}', [ApiController::class, 'getSaldoByRfid']);

    // Topup API (Role 2 / Siswa)
    Route::post('/topup', [ApiController::class, 'generateTopup']);
    Route::get('/topup', [ApiController::class, 'getTopup']);
    Route::get('/topup/{id}', [ApiController::class, 'detailTopup']);

    // Bank API
    Route::get('/bank', [ApiController::class, 'getBanks']);
    Route::get('/banks', [ApiController::class, 'getBanks']);

    // Exam API
    Route::prefix('exam')->group(function () {
        // More specific routes first
        Route::get('/teacher/list', [ApiController::class, 'teacherExamList']);
        Route::get('/teacher/detail/{id}', [ApiController::class, 'teacherExamDetail']);

        Route::get('/', [ApiController::class, 'listExam']);
        Route::get('/{id}', [ApiController::class, 'detailExam']);
        Route::post('/save-progress', [ApiController::class, 'saveProgress']);
        Route::post('/submit', [ApiController::class, 'submitExam']);
        Route::post('/pay/generate', [ApiController::class, 'generateExamQris']);
        // Route::post('/pay/simulate', [ApiController::class, 'payExamSimulation']);
    });

    // Halaqah API (Role 2 / Siswa & Role 3 / Guru)
    Route::get('/halaqah', [ApiController::class, 'getHalaqah']);
    Route::get('/halaqah/{id}', [ApiController::class, 'getHalaqahDetail']);
    Route::post('/halaqah', [ApiController::class, 'postHalaqahStudent']);
    Route::post('/halaqah/student', [ApiController::class, 'postHalaqahStudent']);

    // Alias routes for halaqoh
    Route::get('/halaqoh', [ApiController::class, 'getHalaqah']);
    Route::get('/halaqoh/{id}', [ApiController::class, 'getHalaqahDetail']);
    Route::post('/halaqoh', [ApiController::class, 'postHalaqahStudent']);
    Route::post('/halaqoh/student', [ApiController::class, 'postHalaqahStudent']);
});
