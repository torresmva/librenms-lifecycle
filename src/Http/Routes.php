<?php

namespace EolNetwork\LibreNMS\Http;

use EolNetwork\LibreNMS\Plugin;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * LibreNMS normally runs with a route cache (the Docker image builds one at start).
 * When the cache was built before this package was installed, routes added in a
 * package's boot() are thrown away when the cache loads. Laravel's hook for loading
 * cached routes lets us add ours right after the cache, so they exist either way.
 */
final class Routes
{
    public static function define(): void
    {
        Route::middleware(['web', 'auth'])->prefix('plugin/' . Plugin::NAME)->group(function () {
            Route::get('export.csv', [ExportController::class, 'csv'])->name('eol-network.export');
            Route::get('plans', [PlansController::class, 'index'])->name('eol-network.plans');
            Route::get('plans/device/{device}', [PlansController::class, 'device'])->whereNumber('device')->name('eol-network.plans.device');
            Route::get('review.csv', [ExportController::class, 'review'])->name('eol-network.review');
            Route::get('summary', [SummaryController::class, 'index'])->name('eol-network.summary');
            Route::get('overrides', [OverridesController::class, 'index'])->name('eol-network.overrides');
            Route::middleware('can:plugin.admin')->group(function () {
                Route::post('override', [OverrideController::class, 'save'])->name('eol-network.override');
                Route::post('plan', [PlanController::class, 'save'])->name('eol-network.plan');
                Route::post('alert-rules', [AlertRulesController::class, 'store'])->name('eol-network.alert-rules');
            });
        });
    }

    public static function register($app): void
    {
        if (! $app->routesAreCached()) {
            self::define();

            return;
        }

        // chain whatever cached-route loader was set before us (none in stock LibreNMS)
        $prop = new \ReflectionProperty(RouteServiceProvider::class, 'alwaysLoadCachedRoutesUsing');
        $previous = $prop->getValue();

        RouteServiceProvider::loadCachedRoutesUsing(function () use ($app, $previous) {
            $app->booted(function () use ($app, $previous) {
                if ($previous) {
                    $app->call($previous);
                } else {
                    require $app->getCachedRoutesPath();
                }
                self::define();
                $app['router']->getRoutes()->refreshNameLookups();
            });
        });
    }
}
