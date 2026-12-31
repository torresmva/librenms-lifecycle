<?php

namespace EolNetwork\LibreNMS;

use EolNetwork\LibreNMS\Console\SyncCommand;
use EolNetwork\LibreNMS\Support\SettingsGuard;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

class EolNetworkServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        \App\Models\Plugin::observe(SettingsGuard::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                // Cheap every-minute check (one query); the command decides whether a sync
                // is due: sync_hours elapsed, a backlog left, or "Sync now" pressed.
                // Not runInBackground(): librenms-scheduler.service is a oneshot systemd unit
                // and stops whatever is still running when schedule:run exits.
                $schedule->command('eol-network:sync --if-due')
                    ->everyMinute()
                    ->withoutOverlapping(120)
                    ->onOneServer()
                    ->createMutexNameUsing('eol-network/sync');
            });
        }

        try {
            $manager = $this->app->make(PluginManagerInterface::class);
            $manager->publishHook(Plugin::NAME, DeviceOverviewHook::class, Hooks\DeviceOverview::class);
            $manager->publishHook(Plugin::NAME, MenuEntryHook::class, Hooks\Menu::class);
            $manager->publishHook(Plugin::NAME, SinglePageHook::class, Hooks\Page::class);
            $manager->publishHook(Plugin::NAME, SettingsHook::class, Hooks\Settings::class);

            if (! $manager->pluginEnabled(Plugin::NAME)) {
                return;
            }
        } catch (\Throwable $e) {
            // DB not reachable yet (install, migrate): stay out of the way
            Log::debug('eol-network plugin not booted: ' . $e->getMessage());

            return;
        }

        if (! $this->app->runningInConsole()) {
            self::ensureSchema(); // lnms migrate covers the shell; the web must not wait for it
        }
        $this->loadViewsFrom(__DIR__ . '/../resources/views', Plugin::NAME);
        Http\Routes::register($this->app);
    }

    /**
     * LibreNMS runs migrations only from `lnms migrate` (daily.sh, container start), not from
     * plugin:add or plugin:enable. So the plugin creates or upgrades its own tables the first
     * time it is used: once per set of migration files, under a lock, remembered in the cache.
     */
    public static function ensureSchema(): void
    {
        $dir = realpath(__DIR__ . '/../database/migrations');
        $key = 'eol-network:schema:' . md5(implode(',', array_map('basename', glob($dir . '/*.php') ?: [])));
        try {
            if (Cache::get($key)) {
                return;
            }
            Cache::lock('eol-network:migrate', 120)->block(30, function () use ($dir, $key) {
                if (! Cache::get($key)) {
                    Artisan::call('migrate', ['--path' => $dir, '--realpath' => true, '--force' => true]);
                    Cache::forever($key, true);
                }
            });
        } catch (\Throwable $e) {
            Log::error('eol-network: could not create its tables; run `lnms migrate`: ' . $e->getMessage());
        }
    }
}
