<?php

use Illuminate\Support\Facades\Route;
use Uniparticle\FilamentEngagement\Http\AuthenticateApiKey;
use Uniparticle\FilamentEngagement\Http\BusinessController;
use Uniparticle\FilamentEngagement\Http\ReportController;
use Uniparticle\FilamentEngagement\Models\ApiKey;

// outside the "api" group: its own authentication and rate limit, and not counted as application usage
Route::prefix(config('engagement.reports.path'))
    ->middleware('throttle:engagement-reports')
    ->group(function () {
        Route::middleware(AuthenticateApiKey::class . ':' . ApiKey::REPORTS)->group(function () {
            Route::get('options', [ReportController::class, 'options'])->name('engagement.reports.options');
            Route::get('summary', [ReportController::class, 'summary'])->name('engagement.reports.summary');
            Route::get('timeseries', [ReportController::class, 'timeseries'])->name('engagement.reports.timeseries');
            Route::get('breakdown', [ReportController::class, 'breakdown'])->name('engagement.reports.breakdown');
            Route::get('content', [ReportController::class, 'contents'])->name('engagement.reports.contents');
            Route::get('content/{type}/{id}', [ReportController::class, 'content'])
                ->where(['type' => '[a-z][a-z0-9_]{0,39}', 'id' => '[A-Za-z0-9._:\-]{1,64}'])
                ->name('engagement.reports.content');

            // a report that identifies people also asks for "users" access
            Route::get('business', [BusinessController::class, 'index'])->name('engagement.reports.business');
            Route::get('business/{report}', [BusinessController::class, 'show'])
                ->where('report', '[a-z][a-z0-9\-]{0,39}')
                ->name('engagement.reports.business.show');
        });

        Route::middleware(AuthenticateApiKey::class . ':' . ApiKey::USERS)->group(function () {
            Route::get('users', [ReportController::class, 'users'])->name('engagement.reports.users');
            Route::get('user-events', [ReportController::class, 'userEvents'])->name('engagement.reports.user-events');
        });
    });
