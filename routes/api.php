<?php

use App\Http\Controllers\Api\PublisherAppsController;
use App\Http\Controllers\Api\PublisherReportController;
use App\Http\Controllers\Api\PublisherUnitsController;
use App\Http\Controllers\Api\RewardedController;
use App\Http\Controllers\ConnectController;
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

// Connect flow: exchange an authorization code for a per-app token.
Route::post('v1/connect/token', [ConnectController::class, 'token'])->middleware('throttle:connect')->name('connect.token');

/*
| Adserver integration, authenticated with the publisher API key (Bearer).
*/
Route::prefix('v1')->middleware('publisher.api')->group(function () {
    Route::post('mediation/rewarded/{unit}/ad', [RewardedController::class, 'mediationAd'])
        ->where('unit', 'ru_[a-z0-9]{8,40}')->middleware('throttle:mediation')->name('mediation.rewarded');
    Route::middleware('throttle:publisher-api')->group(function () {
        Route::get('publisher/units', [PublisherUnitsController::class, 'units'])->name('api.publisher.units');
        Route::get('publisher/report', [PublisherUnitsController::class, 'report'])->name('api.publisher.report');
        Route::get('publisher/me', [PublisherAppsController::class, 'me'])->name('api.publisher.me');
        Route::get('publisher/sites', [PublisherAppsController::class, 'index'])->name('api.publisher.sites');
        Route::post('publisher/sites', [PublisherAppsController::class, 'storeSite'])->name('api.publisher.sites.store');
        Route::post('publisher/sites/{site}/units', [PublisherAppsController::class, 'storeUnit'])->name('api.publisher.units.store');
        Route::delete('connect/token', [ConnectController::class, 'revokeSelf'])->name('connect.revoke');
    });
});
