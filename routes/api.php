<?php

use App\Http\Controllers\Api\PublisherReportController;
use App\Http\Controllers\Api\PublisherUnitsController;
use App\Http\Controllers\Api\RewardedController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes (prefix /api, stateless)
|--------------------------------------------------------------------------
*/

// Legacy CSV publisher report.
Route::get('publisher_reports', PublisherReportController::class)
    ->middleware(['throttle:publisher-api', 'publisher.api'])
    ->name('api.publisher_reports');

/*
| Rewarded ads (liberty-ads-sdk/docs/PROTOCOL.md). Unauthenticated: the unit
| key is public and every impression is bound to a random token.
*/
Route::prefix('v1/rewarded')->name('rewarded.')->group(function () {
    Route::get('{unit}/ad', [RewardedController::class, 'ad'])
        ->where('unit', 'ru_[a-z0-9]{8,40}')->middleware('throttle:rewarded')->name('ad');
    Route::middleware('throttle:rewarded-track')->group(function () {
        Route::post('i/{token}/start', [RewardedController::class, 'start'])->name('start');
        Route::post('i/{token}/complete', [RewardedController::class, 'complete'])->name('complete');
        Route::get('i/{token}/click', [RewardedController::class, 'click'])->name('click');
    });
});

/*
| Adserver integration, authenticated with the publisher API key (Bearer).
*/
Route::prefix('v1')->middleware('publisher.api')->group(function () {
    Route::post('mediation/rewarded/{unit}/ad', [RewardedController::class, 'mediationAd'])
        ->where('unit', 'ru_[a-z0-9]{8,40}')->middleware('throttle:mediation')->name('mediation.rewarded');
    Route::middleware('throttle:publisher-api')->group(function () {
        Route::get('publisher/units', [PublisherUnitsController::class, 'units'])->name('api.publisher.units');
        Route::get('publisher/report', [PublisherUnitsController::class, 'report'])->name('api.publisher.report');
    });
});
