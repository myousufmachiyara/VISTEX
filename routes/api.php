<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\{
    AuthApiController,
    ChallanApiController,
    PurchaseOrderApiController,
    PdcApiController,
};

Route::post('/login', [AuthApiController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthApiController::class, 'logout']);
    Route::get('/me', [AuthApiController::class, 'me']);

    // Challan
    // Incharge inspection (registered before /challans/{id})
    Route::get('/challans/pending-review', [ChallanApiController::class, 'pendingReview']);
    Route::get('/challans/{id}/review', [ChallanApiController::class, 'reviewData']);
    Route::post('/challans/{id}/review', [ChallanApiController::class, 'review']);

    Route::get('/challans', [ChallanApiController::class, 'index']);
    Route::get('/challans/categories', [ChallanApiController::class, 'categories']);
    Route::get('/challans/category-pos', [ChallanApiController::class, 'categoryPos']);
    Route::get('/challans/po-expected-items/{poId}', [ChallanApiController::class, 'poExpectedItems']);
    Route::get('/challans/{id}', [ChallanApiController::class, 'show']);
    Route::post('/challans', [ChallanApiController::class, 'store']);
    Route::post('/challans/direct', [ChallanApiController::class, 'storeDirect']);
    Route::post('/challans/{id}/update', [ChallanApiController::class, 'update']); // multipart, so POST

    // Challan OUT: gate passes waiting at the gate
    Route::get('/gate-passes', [\App\Http\Controllers\Api\GatePassApiController::class, 'index']);
    Route::get('/gate-passes/{id}', [\App\Http\Controllers\Api\GatePassApiController::class, 'show']);
    Route::post('/gate-passes/{id}/dispatch', [\App\Http\Controllers\Api\GatePassApiController::class, 'dispatch']);

    // QC of processed fabric (kanta)
    Route::get('/qc', [\App\Http\Controllers\Api\QcApiController::class, 'index']);
    Route::post('/qc/start/{receivingId}', [\App\Http\Controllers\Api\QcApiController::class, 'start']);
    Route::get('/qc/{id}', [\App\Http\Controllers\Api\QcApiController::class, 'show']);
    Route::post('/qc/{id}', [\App\Http\Controllers\Api\QcApiController::class, 'update']);

    // Purchase Orders (read-only for mobile, for now)
    Route::get('/purchase-orders', [PurchaseOrderApiController::class, 'index']);
    Route::get('/purchase-orders/{id}', [PurchaseOrderApiController::class, 'show']);

    // PDC (read-only for mobile, for now)
    Route::get('/pdcs', [PdcApiController::class, 'index']);
    Route::get('/pdcs/{id}', [PdcApiController::class, 'show']);

    // ── Mobile app: every web module through the web controllers (see App\Support\Mobile) ──
    Route::prefix('m')->group(function () {
        $m = \App\Http\Controllers\Api\MobileController::class;
        Route::get('menu', [$m, 'menu']);
        Route::get('options/{route}', [$m, 'options'])->where('route', '[A-Za-z0-9_.\-]+');
        Route::get('file', [$m, 'file']);
        Route::get('file-link', [$m, 'fileLink']);
        Route::get('reports', [\App\Http\Controllers\Api\MobileReportController::class, 'index']);
        Route::get('reports/{group}/{key}', [\App\Http\Controllers\Api\MobileReportController::class, 'show']);
        Route::get('{module}/forms/{form}', [$m, 'form']);
        Route::post('{module}/forms/{form}', [$m, 'submit']);
        Route::post('{module}/forms/{form}/preview', [$m, 'preview']);
        Route::post('{module}/{id}/actions/{index}', [$m, 'runAction'])->whereNumber('id')->whereNumber('index');
        Route::get('{module}/{id}', [$m, 'show'])->whereNumber('id');
        Route::get('{module}', [$m, 'index']);
    });
});

// Mobile app: prints / exports opened in the phone's browser through a short-lived signed link
Route::get('m/file-signed', [\App\Http\Controllers\Api\MobileController::class, 'fileSigned'])->name('mobile.file.signed')->middleware('signed');
