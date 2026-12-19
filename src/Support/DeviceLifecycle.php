<?php

namespace EolNetwork\LibreNMS\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps eol_network_device_lifecycle current: one row per device with a confirmed match,
 * which LibreNMS alert rules join on device_id. Devices without confirmed lifecycle data
 * get no row, so they never alert as if they were fine or as if they were end of life.
 */
final class DeviceLifecycle
{
    public const TABLE = 'eol_network_device_lifecycle';

    private const STAMP = 'eol-network:lifecycle-refreshed';

    private const DEFINITE = [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON, Fleet::STATUS_PAST_EOS, Fleet::STATUS_CURRENT];

    /** The alert rules the plugin offers to create; the SQL is LibreNMS's "override query" form (? = device_id). */
    public const RULES = [
        'eol.network: end of support within 90 days' => ['warning',
            'l.end_of_support_date >= CURDATE() AND l.end_of_support_date <= CURDATE() + INTERVAL 90 DAY'],
        'eol.network: past end of support with no plan' => ['warning',
            "l.end_of_support_date < CURDATE() AND (l.plan_decision IS NULL OR l.plan_decision = 'undecided')"],
        'eol.network: known-exploited CVEs recorded for the platform' => ['warning',
            'l.kev_count > 0'],
    ];

    /** @param  Collection<int, object>  $devices  rows from Fleet::devices() */
    public static function refresh(Collection $devices): int
    {
        $now = Carbon::now();
        $date = fn ($d) => $d ? substr((string) $d, 0, 10) : null;
        $rows = $devices
            ->filter(fn ($d) => in_array($d->eol_status, self::DEFINITE, true))
            ->map(fn ($d) => [
                'device_id' => (int) $d->device_id,
                'status' => $d->eol_status,
                'vendor_slug' => $d->vendor_slug,
                'product_id' => $d->product_id,
                'end_of_sale_date' => $date($d->end_of_sale_date),
                'end_of_support_date' => $date($d->last_date_of_support),
                'kev_count' => $d->kev_exposed ? (int) $d->kev_count : 0,
                'plan_decision' => $d->plan->decision ?? null,
                'plan_target_date' => $date($d->plan->target_date ?? null),
                'refreshed_at' => $now,
            ])->values();

        DB::transaction(function () use ($rows) {
            DB::table(self::TABLE)->delete();
            foreach ($rows->chunk(500) as $chunk) {
                DB::table(self::TABLE)->insert($chunk->all());
            }
        });
        Cache::forever(self::STAMP, $now->getTimestamp());

        return $rows->count();
    }

    /** Cheap enough for the every-minute scheduler tick: rebuilds only when older than $maxAge seconds. */
    /**
     * @param  string[]  $accept  confidences treated as definite matches
     *
     * Plans always load here, whatever the plans setting: turning plans off hides them but keeps
     * them, and the "no plan" rule must still see the ones that exist.
     */
    public static function refreshIfStale(array $accept, int $maxAge = 3600): void
    {
        if (Carbon::now()->getTimestamp() - (int) Cache::get(self::STAMP, 0) >= $maxAge) {
            self::refresh((new Fleet($accept, 18, true))->devices());
        }
    }

    /** After a plan or override changes, the next scheduler tick rebuilds the table. */
    public static function markStale(): void
    {
        Cache::forget(self::STAMP);
    }

    public static function ruleQuery(string $condition): string
    {
        // device columns as LibreNMS expects, plus the lifecycle facts under names that cannot clash
        return 'SELECT devices.*, l.status AS eol_status, l.product_id AS eol_part, l.end_of_sale_date AS eol_end_of_sale,'
            . ' l.end_of_support_date AS eol_end_of_support, l.kev_count AS eol_kev_count, l.plan_decision AS eol_plan'
            . ' FROM devices INNER JOIN ' . self::TABLE . ' l ON l.device_id = devices.device_id WHERE devices.device_id = ? AND ' . $condition;
    }

    /** Names of the offered rules that already exist in LibreNMS. */
    public static function existingRules(): array
    {
        return DB::table('alert_rules')->whereIn('name', array_keys(self::RULES))->pluck('name')->all();
    }

    /**
     * Adds the offered rules that do not exist yet, disabled, so an admin reviews them in
     * Alerts > Alert Rules before anything fires. Returns how many were added.
     */
    public static function createRules(): int
    {
        $existing = self::existingRules();
        $added = 0;
        foreach (self::RULES as $name => [$severity, $condition]) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            DB::table('alert_rules')->insert([
                'name' => $name,
                'severity' => $severity,
                'disabled' => 1,
                'query' => self::ruleQuery($condition),
                // the editor needs a valid builder even when the SQL overrides it
                'builder' => json_encode(['condition' => 'AND', 'rules' => [['id' => 'devices.device_id', 'field' => 'devices.device_id', 'type' => 'integer', 'input' => 'number', 'operator' => 'is_not_null', 'value' => null]], 'valid' => true]),
                'extra' => json_encode(['mute' => false, 'count' => 1, 'delay' => 300, 'interval' => 86400, 'invert' => false, 'recovery' => true, 'acknowledgement' => true, 'options' => ['override_query' => true]]),
                'invert_map' => 0,
                'notes' => 'Added by the eol.network lifecycle plugin. Reads eol_network_device_lifecycle, refreshed hourly and after each sync.',
            ]);
            $added++;
        }

        return $added;
    }
}
