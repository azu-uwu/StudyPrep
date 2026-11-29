<?php

use App\Http\Controllers\ListeningPracticeController;
use Illuminate\Support\Facades\Route;

Route::prefix('luyen-tap/nghe')->group(function (): void {
    Route::get('/', [ListeningPracticeController::class, 'index'])
        ->name('luyen-tap.nghe');

    Route::redirect('/mo-ta-hinh', '/luyen-tap/nghe?part=1')
        ->name('luyen-tap.nghe.mo-ta-hinh');

    Route::get('/lam-bai', [ListeningPracticeController::class, 'practice'])
        ->block(30, 15)
        ->name('luyen-tap.nghe.lam-bai');

    Route::post('/nop-bai', [ListeningPracticeController::class, 'submit'])
        ->block(30, 15)
        ->name('luyen-tap.nghe.nop-bai');

    Route::get('/ket-qua', [ListeningPracticeController::class, 'result'])
        ->name('luyen-tap.nghe.ket-qua');

    Route::get('/xem-dap-an', [ListeningPracticeController::class, 'result'])
        ->name('luyen-tap.nghe.xem-dap-an');
});
