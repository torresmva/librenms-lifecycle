<?php

namespace EolNetwork\LibreNMS\Support;

use App\Models\Plugin as PluginRow;
use EolNetwork\LibreNMS\Plugin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * The settings form posts to LibreNMS's own plugin settings route, which stores the
 * submitted array as-is. This observer runs before the row is written and:
 *  - merges the submission over what is stored (a partial post never wipes settings),
 *  - encrypts a newly pasted key, keeps the stored one when the field is left blank,
 *  - clamps numbers and confidences to sane values,
 *  - turns the "Sync now" button into a sync_requested_at timestamp for the scheduler.
 */
final class SettingsGuard
{
    public function saving(PluginRow $row): void
    {
        if ($row->plugin_name !== Plugin::NAME || ! $row->isDirty('settings')) {
            return;
        }

        $stored = (array) ($row->getOriginal('settings') ?? []);
        if (is_string($row->getOriginal('settings'))) {
            $stored = (array) json_decode($row->getOriginal('settings'), true);
        }
        $posted = (array) ($row->settings ?? []);
        $next = array_merge(Plugin::DEFAULTS, $stored);

        // API key
        $newKey = trim((string) ($posted['api_key_new'] ?? ''));
        if (! empty($posted['clear_key'])) {
            $next['api_key'] = '';
        } elseif ($newKey !== '') {
            $next['api_key'] = Crypt::encryptString($newKey);
        }

        // plain options, only when submitted
        $int = fn ($k, $min, $max) => array_key_exists($k, $posted) ? max($min, min($max, (int) $posted[$k])) : $next[$k];
        $next['sync_hours'] = $int('sync_hours', 6, 168);
        $next['recheck_days'] = $int('recheck_days', 1, 90);
        $next['max_items_per_run'] = $int('max_items_per_run', 100, 20000);
        $next['daily_item_budget'] = $int('daily_item_budget', 100, 20000);
        if (array_key_exists('accept_submitted', $posted)) {
            $next['plans_enabled'] = ! empty($posted['plans_enabled']);
            $accept = array_intersect((array) ($posted['accept'] ?? []), ['exact', 'prefix', 'family', 'search']);
            $next['accept'] = array_values(array_unique(array_merge(['exact'], $accept)));
        }
        if (! empty($posted['sync_now'])) {
            $next['sync_requested_at'] = Carbon::now()->toIso8601String();
        }
        if (array_key_exists('sync_requested_at', $posted) && $posted['sync_requested_at'] === null) {
            $next['sync_requested_at'] = null; // cleared by the sync command
        }
        // base_url is deliberately not settable from the form

        $row->settings = array_intersect_key($next, Plugin::DEFAULTS + ['sync_requested_at' => null]);
    }
}
