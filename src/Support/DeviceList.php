<?php

namespace EolNetwork\LibreNMS\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The device list behind the plans page and its CSV export: filters in, rows out. */
final class DeviceList
{
    public const SCOPES = [
        'attention' => 'Past or ending support',
        'past_support' => 'Past end of support',
        'support_ending' => 'Support ending',
        'past_sale' => 'End of sale',
        'as_of' => 'Past a milestone by a date',
        'all' => 'All with lifecycle data',
    ];

    public const MILESTONES = ['support' => 'End of support', 'sale' => 'End of sale'];

    public const PLAN_FILTERS = [
        '' => 'Any plan state',
        'none' => 'No plan',
        'planned' => 'Has a plan',
        'replace' => 'Replace',
        'extend' => 'Run past support',
        'retire' => 'Retire',
        'undecided' => 'Undecided',
    ];

    public const WINDOWS = [6, 12, 18, 24, 36];

    /**
     * Normalised filters from query parameters; anything unknown or malformed falls back to its default.
     *
     * @return array{scope: string, plan: string, vendor: string, q: string, window: string, milestone: string, asof: string}
     */
    public static function filters(array $p): array
    {
        $s = fn (string $k, string $default = '') => is_scalar($p[$k] ?? null) ? trim((string) $p[$k]) : $default;
        $window = (int) $s('window', '18');
        $asof = $s('asof');

        return [
            'scope' => isset(self::SCOPES[$s('scope')]) ? $s('scope') : 'attention',
            'plan' => array_key_exists($s('plan'), self::PLAN_FILTERS) ? $s('plan') : '',
            'vendor' => mb_substr($s('vendor'), 0, 64),
            'q' => mb_substr($s('q'), 0, 191),
            'window' => (string) (in_array($window, self::WINDOWS, true) ? $window : 18),
            'milestone' => isset(self::MILESTONES[$s('milestone')]) ? $s('milestone') : 'support',
            'asof' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $asof) && strtotime($asof) ? $asof : Carbon::today()->addYear()->toDateString(),
        ];
    }

    /** @param  Collection<int, object>  $rows  devices from Fleet with confirmed lifecycle data */
    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = match ($f['scope']) {
            'attention' => $rows->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON]),
            'all' => $rows,
            // the milestone falls on or before the chosen date ("what is unsupported by 2027-06-30?")
            'as_of' => $rows->filter(fn ($r) => ($d = self::milestone($r, $f['milestone'])) && $d <= $f['asof']),
            default => $rows->where('eol_status', $f['scope']),
        };
        $rows = match ($f['plan']) {
            '' => $rows,
            'none' => $rows->whereNull('plan'),
            'planned' => $rows->whereNotNull('plan'),
            default => $rows->filter(fn ($r) => $r->plan && $r->plan->decision === $f['plan']),
        };
        if ($f['vendor'] !== '') {
            $rows = $rows->where('vendor_slug', $f['vendor']);
        }
        if ($f['q'] !== '') {
            $q = mb_strtolower($f['q']);
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower(implode(' ', [
                $r->hostname, $r->sysName ?? '', $r->display ?? '', $r->location ?? '', $r->hardware, $r->product_id, $r->vendor_slug,
                $r->serial ?? '', $r->plan->owner ?? '', $r->plan->successor ?? '',
            ])), $q));
        }

        return $rows->sortBy(fn ($r) => [$r->last_date_of_support ?? '9999-12-31', $r->end_of_sale_date ?? '9999-12-31', $r->hostname])->values();
    }

    public static function milestone(object $r, string $which): ?string
    {
        $d = $which === 'sale' ? ($r->end_of_sale_date ?? null) : ($r->last_date_of_support ?? null);

        return $d ? substr((string) $d, 0, 10) : null;
    }
}
