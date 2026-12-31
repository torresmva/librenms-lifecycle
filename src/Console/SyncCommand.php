<?php

namespace EolNetwork\LibreNMS\Console;

use EolNetwork\LibreNMS\Api\EolClient;
use EolNetwork\LibreNMS\Models\EolRun;
use EolNetwork\LibreNMS\Plugin;
use EolNetwork\LibreNMS\Support\DeviceLifecycle;
use EolNetwork\LibreNMS\Support\Settings;
use EolNetwork\LibreNMS\Sync\Syncer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

class SyncCommand extends Command
{
    /** Seconds a sync run by the scheduler may keep starting lookups. */
    private const SCHEDULER_SECONDS = 45;

    protected $signature = 'eol-network:sync
        {--if-due : as the scheduler runs it: only when a sync is due, and with its time limit}
        {--trigger=cli : recorded on the run (cli | schedule | manual)}';

    protected $description = 'Match LibreNMS device models against eol.network and refresh lifecycle + KEV data';

    public function handle(PluginManagerInterface $manager): int
    {
        if (! $manager->pluginEnabled(Plugin::NAME)) {
            $this->line('eol-network plugin is disabled; nothing to do.');

            return self::SUCCESS;
        }

        \EolNetwork\LibreNMS\EolNetworkServiceProvider::ensureSchema();
        $s = Settings::make();
        try {
            return $this->sync($s);
        } finally {
            // the per-device table LibreNMS alert rules read: after each sync, and at least hourly
            try {
                DeviceLifecycle::refreshIfStale((array) $s->get('accept'));
            } catch (\Throwable $e) {
                $this->warn('Could not refresh the lifecycle table for alert rules: ' . $e->getMessage());
            }
        }
    }

    private function sync(Settings $s): int
    {
        $key = $s->apiKey();
        if ($key === null) {
            $this->warn('No eol.network integration key set (Plugins > eol-network > Settings).');

            return $this->option('if-due') ? self::SUCCESS : self::FAILURE;
        }

        $trigger = (string) $this->option('trigger');
        if ($this->option('if-due')) {
            if ($s->syncRequestedAt() !== null) {
                $trigger = 'manual';
            } elseif ($this->isDue((int) $s->get('sync_hours'))) {
                $trigger = 'schedule';
            } else {
                return self::SUCCESS;
            }
        }
        if ($s->syncRequestedAt() !== null) {
            $s->clearSyncRequest();
        }

        // one sync at a time, scheduled or by hand, so two runs never spend the budget twice
        $lock = Cache::lock('eol-network:sync', 7200);
        if (! $lock->get()) {
            $this->warn('Another eol.network sync is running.');

            return self::SUCCESS;
        }
        try {
            $left = self::budgetLeft($s);
            if ($left < 1) {
                $this->warn('Daily item budget used up; next sync when the 24 h window frees some.');

                return self::SUCCESS;
            }
            $limit = $this->option('if-due') ? self::SCHEDULER_SECONDS : 0;
            $run = self::syncer($s, $key, $left, $limit)->run($trigger);
            DeviceLifecycle::markStale();
        } finally {
            $lock->release();
        }

        $this->line(sprintf(
            '%s: %d models in LibreNMS, %d queried, %d matched, %d KEV refreshed; %d API calls, %d quota items%s',
            $run->status, $run->models_total, $run->models_queried, $run->models_matched,
            $run->kev_refreshed, $run->api_calls, $run->api_items, $run->message ? " ({$run->message})" : ''
        ));

        return $run->status === 'failed' ? self::FAILURE : self::SUCCESS;
    }

    public static function syncer(Settings $s, string $key, int $budgetLeft, int $maxSeconds = 0): Syncer
    {
        return new Syncer(
            // the key is only ever sent over https
            new EolClient($key, str_starts_with((string) $s->get('base_url'), 'https://') ? (string) $s->get('base_url') : Plugin::DEFAULT_BASE_URL),
            max(1, (int) $s->get('recheck_days')),
            min(max(100, (int) $s->get('max_items_per_run')), $budgetLeft),
            maxSeconds: $maxSeconds,
        );
    }

    /** Quota items still allowed in the rolling 24 h window. */
    public static function budgetLeft(Settings $s): int
    {
        $used = (int) EolRun::query()->where('started_at', '>', Carbon::now()->subDay())->sum('api_items');

        return max(0, min(20000, (int) $s->get('daily_item_budget')) - $used);
    }

    private function isDue(int $hours): bool
    {
        $last = EolRun::query()->where('trigger', '!=', 'override')->latest('started_at')->first();
        if (! $last) {
            return true;
        }
        if (in_array($last->status, ['failed', 'partial'], true)) {
            // after a failure (bad key, API down) or with a backlog left: retry hourly, not every minute
            return $last->started_at->lt(Carbon::now()->subHour());
        }

        return $last->started_at->lt(Carbon::now()->subHours(max(1, $hours)));
    }
}
