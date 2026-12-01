<?php

use Illuminate\Support\Facades\Route;
use Uniparticle\FilamentEngagement\Http\AuthenticateApiKey;
use Uniparticle\FilamentEngagement\Http\CampaignController;
use Uniparticle\FilamentEngagement\Http\PushPreferencesController;
use Uniparticle\FilamentEngagement\Http\PushReportController;
use Uniparticle\FilamentEngagement\Http\SegmentController;
use Uniparticle\FilamentEngagement\Models\ApiKey;

$key = fn (string $ability) => ['throttle:engagement-reports', AuthenticateApiKey::class . ':' . $ability];

// for the app's own users, with their login token
Route::middleware('throttle:engagement-preferences')->group(function () {
    Route::get(config('engagement.push.preferences_path'), [PushPreferencesController::class, 'show'])
        ->name('engagement.preferences.show');
    Route::put(config('engagement.push.preferences_path'), [PushPreferencesController::class, 'update'])
        ->name('engagement.preferences.update');
});

Route::get(config('engagement.reports.path') . '/push', PushReportController::class)
    ->middleware($key(ApiKey::REPORTS))
    ->name('engagement.reports.push');

Route::prefix(config('engagement.management_api.path'))->group(function () use ($key) {
    Route::middleware($key(ApiKey::REPORTS))->group(function () {
        Route::get('segment-rules', [SegmentController::class, 'rules'])->name('engagement.segments.rules');
        Route::get('segments', [SegmentController::class, 'index'])->name('engagement.segments.index');
        Route::get('segments/{segment}', [SegmentController::class, 'show'])->whereNumber('segment')->name('engagement.segments.show');
        Route::get('campaigns', [CampaignController::class, 'index'])->name('engagement.campaigns.index');
        Route::get('campaigns/{code}', [CampaignController::class, 'show'])
            ->where('code', '[A-Za-z0-9._\-]{1,64}')
            ->name('engagement.campaigns.show');
    });

    Route::middleware($key(ApiKey::USERS))->group(function () {
        Route::get('segments/{segment}/users', [SegmentController::class, 'users'])->whereNumber('segment')->name('engagement.segments.users');
    });

    Route::middleware($key(ApiKey::SEGMENTS))->group(function () {
        Route::post('segments/preview', [SegmentController::class, 'preview'])->name('engagement.segments.preview');
        Route::post('segments', [SegmentController::class, 'store'])->name('engagement.segments.store');
        Route::put('segments/{segment}', [SegmentController::class, 'update'])->whereNumber('segment')->name('engagement.segments.update');
        Route::delete('segments/{segment}', [SegmentController::class, 'destroy'])->whereNumber('segment')->name('engagement.segments.destroy');
        Route::post('segments/{segment}/refresh', [SegmentController::class, 'refresh'])->whereNumber('segment')->name('engagement.segments.refresh');
        Route::post('campaigns/preview', [CampaignController::class, 'preview'])->name('engagement.campaigns.preview');
    });

    // sending cannot be undone, so it has an access of its own
    Route::middleware($key(ApiKey::SEND))->group(function () {
        Route::post('campaigns', [CampaignController::class, 'store'])->name('engagement.campaigns.store');
    });
});
