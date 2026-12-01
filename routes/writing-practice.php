<?php

use App\Http\Controllers\WritingPracticeController;
use Illuminate\Support\Facades\Route;

Route::get('/luyen-tap/viet', [WritingPracticeController::class, 'index'])
    ->name('luyen-tap.viet');

Route::redirect('/luyen-tap/viet-cau', '/luyen-tap/viet#mo-ta-hinh')
    ->name('luyen-tap.viet-cau');

Route::redirect('/luyen-tap/viet-doan', '/luyen-tap/viet#tra-loi-email')
    ->name('luyen-tap.viet-doan');

Route::middleware('auth')
    ->prefix('luyen-tap/viet')
    ->name('luyen-tap.viet.')
    ->group(function (): void {
        Route::get('/danh-sach/{type}', [WritingPracticeController::class, 'questions'])
            ->whereIn('type', ['mo-ta-hinh', 'tra-loi-email', 'bai-luan'])
            ->name('danh-sach');

        Route::post('/bat-dau/{type}/{question}', [WritingPracticeController::class, 'start'])
            ->whereIn('type', ['mo-ta-hinh', 'tra-loi-email', 'bai-luan'])
            ->whereNumber('question')
            ->name('bat-dau');

        Route::get('/lam-bai/{attempt}', [WritingPracticeController::class, 'show'])
            ->whereNumber('attempt')
            ->name('lam-bai');

        Route::post('/nop-bai/{attempt}', [WritingPracticeController::class, 'submit'])
            ->whereNumber('attempt')
            ->name('nop-bai');

        Route::get('/ket-qua/{attempt}', [WritingPracticeController::class, 'result'])
            ->whereNumber('attempt')
            ->name('ket-qua');

        Route::post('/danh-gia/{attempt}', [WritingPracticeController::class, 'evaluate'])
            ->whereNumber('attempt')
            ->name('danh-gia');

        Route::delete('/bai-da-nop/{attempt}', [WritingPracticeController::class, 'destroy'])
            ->whereNumber('attempt')
            ->name('xoa-bai');
    });
