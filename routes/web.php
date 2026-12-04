<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\CampaignBlockController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ConnectController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\DisplayAdController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TargetOnlyController;
use App\Http\Controllers\WidgetController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::view('/', 'welcome')->name('welcome');

/*
| Authentication
*/
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');

    Route::get('password/reset', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('password/email', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')->name('password.email');
    Route::get('password/reset/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('password/reset', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')->name('password.update');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

/*
| Public ad serving. These responses are embedded cross-origin by publishers
| (iframes / mobile SDK WebViews), see SecurityHeaders::EMBEDDABLE_ROUTES.
| Registered before the "ads" resource so ads/{ad} does not capture them.
| They are stateless: no session, cookies or CSRF token per impression.
*/
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function () {
    Route::get('ads/randomad', [DisplayAdController::class, 'random'])->name('ads.random');
    Route::get('ads/click', [DisplayAdController::class, 'click'])->middleware('throttle:ad-click')->name('ads.click');
});

/*
| Stripe webhook (CSRF exempt, signature verified in the controller).
*/
Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

/*
| Signed in, email not necessarily confirmed yet: confirming it, or fixing a
| mistyped address.
*/
// auth.session signs a session out once the account's password changes elsewhere (any session driver).
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::put('account/email', [AccountSecurityController::class, 'requestEmailChange'])
        ->middleware('throttle:6,1')->name('account.email');
    Route::get('account/email/confirm/{user}/{hash}', [AccountSecurityController::class, 'confirmEmailChange'])
        ->middleware(['signed', 'throttle:6,1'])->name('account.email.confirm');
});

/*
| Authenticated application (confirmed email)
*/
Route::middleware(['auth', 'auth.session', 'verified'])->group(function () {
    Route::get('home', HomeController::class)->name('home');
    Route::put('account/password', [AccountSecurityController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('account.password');
    Route::post('account/email/cancel', [AccountSecurityController::class, 'cancelEmailChange'])->name('account.email.cancel');

    // "Connect with Liberty" for adservers (see ConnectController).
    Route::get('connect/authorize', [ConnectController::class, 'authorizeForm'])->name('connect.authorize');
    Route::post('connect/authorize', [ConnectController::class, 'approve'])->name('connect.approve');
    Route::post('account/tokens/{token}/revoke', [AccountController::class, 'revokeToken'])->name('account.tokens.revoke');

    Route::get('account', [AccountController::class, 'index'])->name('account');
    Route::post('account/api-key', [AccountController::class, 'rotateApiKey'])->name('account.api-key');
    Route::post('account/deposit', [DepositController::class, 'store'])->name('deposits.store');

    // Advertiser: campaigns, targeting and ads.
    Route::resource('campaigns', CampaignController::class)->except(['edit', 'destroy']);
    Route::controller(CampaignController::class)->prefix('campaigns/{campaign}')->name('campaigns.')->group(function () {
        Route::get('settings', 'settings')->name('settings');
        Route::get('content', 'content')->name('content');
        Route::get('targeting', 'targeting')->name('targeting');
        Route::post('targeting', 'updateTargetingMode')->name('targeting.update');
        Route::post('ajax_enable', 'enable')->name('enable');
        Route::post('ajax_disable', 'disable')->name('disable');
    });
    Route::resource('campaign_blocks', CampaignBlockController::class)->only(['store', 'destroy']);
    Route::resource('targetonly', TargetOnlyController::class)->only(['store', 'destroy']);

    Route::resource('ads', AdController::class)->except(['index']);
    Route::post('ads/{ad}/ajax_enable', [AdController::class, 'enable'])->name('ads.enable');
    Route::post('ads/{ad}/ajax_disable', [AdController::class, 'disable'])->name('ads.disable');

    // Publisher: sites, widgets (ad units) and blocks.
    Route::resource('sites', SiteController::class)->except(['edit']);
    Route::controller(SiteController::class)->prefix('sites/{site}')->name('sites.')->group(function () {
        Route::get('settings', 'settings')->name('settings');
        Route::get('content', 'content')->name('content');
        Route::get('targeting', 'targeting')->name('targeting');
    });
    Route::resource('blocks', BlockController::class)->only(['store', 'destroy']);
    Route::resource('widgets', WidgetController::class);
    Route::post('widgets/{widget}/secret', [WidgetController::class, 'rotateSecret'])->name('widgets.secret');

    // Network administration.
    Route::middleware('can:admin')->prefix('admin')->name('admin.')->controller(AdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('ads/{ad}/approve', 'approveAd')->name('ads.approve');
        Route::post('ads/{ad}/deny', 'denyAd')->name('ads.deny');
        Route::post('ads/{ad}/reset', 'resetAd')->name('ads.reset');
        Route::post('sites/{site}/approve', 'approveSite')->name('sites.approve');
        Route::post('sites/{site}/deny', 'denySite')->name('sites.deny');
        Route::post('sites/{site}/reset', 'resetSite')->name('sites.reset');
        Route::post('users/{user}/credits', 'adjustCredits')->name('users.credits');
    });
});
