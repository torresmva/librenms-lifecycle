<?php

namespace EolNetwork\LibreNMS\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read side: joins LibreNMS devices to the cached matches. Never calls the API.
 */
final class Fleet
{
    public const STATUS_PAST_LDOS = 'past_support';

    public const STATUS_LDOS_SOON = 'support_ending';

    public const STATUS_PAST_EOS = 'past_sale';

    public const STATUS_CURRENT = 'current';

    public const STATUS_POSSIBLE = 'possible';

    public const STATUS_UNMATCHED = 'unmatched';       // nothing in eol.network resembles this part

    public const STATUS_UNCONFIRMED = 'unconfirmed';   // eol.network has related parts, not this one

    public const STATUS_NOT_COVERED = 'not_covered';   // vendor not on eol.network

    public const STATUS_NOT_SYNCED = 'not_synced';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_OVERRIDE_BAD = 'override_bad';

    public const STATUS_NO_DATES = 'no_dates';      // matched, but the record has no end of sale or end of support date

    public const LABELS = [
        self::STATUS_PAST_LDOS => 'Past end of support',
        self::STATUS_LDOS_SOON => 'Support ending',
        self::STATUS_PAST_EOS => 'End of sale',
        self::STATUS_CURRENT => 'Current',
        self::STATUS_POSSIBLE => 'Possible match',
        self::STATUS_UNMATCHED => 'No EOL notice found',
        self::STATUS_UNCONFIRMED => 'Part not confirmed',
        self::STATUS_NOT_COVERED => 'Vendor not covered',
        self::STATUS_NOT_SYNCED => 'Not synced yet',
        self::STATUS_IGNORED => 'Not tracked',
        self::STATUS_OVERRIDE_BAD => 'Override not found',
        self::STATUS_NO_DATES => 'No dates published',
    ];

    /** @param string[] $accept confidences treated as definite matches */
    public function __construct(private array $accept = ['exact', 'prefix'], private int $windowMonths = 18, private bool $withPlans = false)
    {
    }

    /**
     * Every device with its match and lifecycle columns, plus a computed `eol_status`.
     *
     * @param  mixed  $deviceIds  restrict to these devices: ids, or a query selecting device_id
     *                            (a subquery keeps large installs under the placeholder limit)
     */
    public function devices(mixed $deviceIds = null): Collection
    {
        $q = DB::table('devices as d')
            ->leftJoin('eol_network_models as m', function ($j) {
                $j->on('m.os', '=', 'd.os')->on('m.hardware', '=', DB::raw('TRIM(d.hardware)'));
            })
            // a pinned override replaces the automatic match
            ->leftJoin('eol_network_products as p', function ($j) {
                $j->on('p.vendor_slug', '=', DB::raw("CASE WHEN m.override_mode = 'pin' THEN m.override_vendor_slug ELSE m.vendor_slug END"))
                  ->on('p.product_id', '=', DB::raw("CASE WHEN m.override_mode = 'pin' THEN m.override_product_id ELSE m.product_id END"));
            })
            ->leftJoin('locations as l', 'l.id', '=', 'd.location_id')
            ->select([
                'd.device_id', 'd.hostname', 'd.sysName', 'd.display', 'd.os', 'd.hardware', 'd.serial', 'd.status', 'd.disabled',
                'l.location',
                'm.id as model_id', 'm.error_code', 'm.matched', 'm.confidence', 'm.matched_at', 'm.query', 'm.chassis_model',
                'm.vendor_slug as auto_vendor_slug', 'm.product_id as auto_product_id',
                'm.override_mode', 'm.override_vendor_slug', 'm.override_product_id', 'm.override_error', 'm.override_by', 'm.override_at',
                'p.vendor_slug', 'p.product_id', 'p.product_name',
                'p.end_of_sale_date', 'p.last_date_of_support', 'p.end_of_sw_maintenance_date',
                'p.end_of_vuln_security_support_date', 'p.url',
                'p.kev_exposed', 'p.kev_count',
            ]);
        if ($deviceIds !== null) {
            $q->whereIn('d.device_id', $deviceIds);
        }

        $rows = $q->get();
        $plans = $this->withPlans ? $this->plans($rows) : [null, null];

        return $rows->map(function ($r) use ($plans) {
            $r->name = $r->display ?: ($r->sysName ?: $r->hostname);
            $r->eol_status = $this->status($r);
            $r->device_plan = $plans[0][$r->device_id] ?? null;
            $r->model_plan = $r->model_id ? ($plans[1][$r->model_id] ?? null) : null;
            $r->plan = $r->device_plan ?? $r->model_plan; // a device plan wins

            return $r;
        });
    }

    /** @return array{0: array<int, object>, 1: array<int, object>} plans by device_id and by model_id */
    private function plans(Collection $rows): array
    {
        // only the plans these rows can use (the device card asks for one device)
        $all = DB::table('eol_network_plans')->whereIn('device_id', $rows->pluck('device_id'))
            ->orWhereIn('model_id', $rows->pluck('model_id')->filter()->unique()->values())->get();

        return [
            $all->whereNotNull('device_id')->keyBy('device_id')->all(),
            $all->whereNotNull('model_id')->keyBy('model_id')->all(),
        ];
    }

    /** eol.network vendor slugs as people write them; anything not listed is capitalised. */
    public const VENDOR_NAMES = ['checkpoint' => 'Check Point', 'johnsoncontrols' => 'Johnson Controls', 'mikrotik' => 'MikroTik', 'dlink' => 'D-Link',
        'paloaltonetworks' => 'Palo Alto Networks', 'hpe' => 'HPE', 'hp' => 'HP', 'f5' => 'F5', 'sonicwall' => 'SonicWall', 'watchguard' => 'WatchGuard',
        'tplink' => 'TP-Link', 'extremenetworks' => 'Extreme Networks', 'apc' => 'APC', 'hpe-aruba' => 'HPE Aruba'];

    public static function vendorName(?string $slug): string
    {
        return $slug ? (self::VENDOR_NAMES[$slug] ?? ucfirst($slug)) : '—';
    }

    public function status(object $r): string
    {
        if (trim((string) ($r->hardware ?? '')) === '' || ! $r->model_id) {
            return self::STATUS_NOT_SYNCED;
        }
        if ($r->override_mode === 'ignore') {
            return self::STATUS_IGNORED;
        }
        if ($r->override_mode === 'pin') {
            if ($r->override_error) {
                return self::STATUS_OVERRIDE_BAD;
            }
            if (! $r->product_id) {
                return self::STATUS_NOT_SYNCED; // pinned, not resolved yet
            }

            return $this->datedStatus($r);
        }
        if (! $r->matched_at) {
            return self::STATUS_NOT_SYNCED;
        }
        if (! $r->matched || ! $r->product_id) {
            // No match never means "current": eol.network cannot tell "nothing announced"
            // from "this string is not an orderable part number". A rejected guess is
            // evidence the family IS in the catalog.
            if (str_starts_with((string) $r->error_code, 'related:')) {
                return self::STATUS_UNCONFIRMED;
            }

            return VendorHint::for($r->os) ? self::STATUS_UNMATCHED : self::STATUS_NOT_COVERED;
        }
        if (! in_array($r->confidence, $this->accept, true)) {
            return self::STATUS_POSSIBLE;
        }

        return $this->datedStatus($r);
    }

    /** A confirmed part with no end of sale and no end of support date is not "current": nothing says it is. */
    private function datedStatus(object $r): string
    {
        if (! $r->end_of_sale_date && ! $r->last_date_of_support) {
            return self::STATUS_NO_DATES;
        }

        return $this->lifecycleStatus($r->end_of_sale_date, $r->last_date_of_support);
    }

    public function lifecycleStatus(?string $eos, ?string $ldos, ?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::today())->toDateString();
        $horizon = Carbon::parse($today)->addMonthsNoOverflow($this->windowMonths)->toDateString();

        if ($ldos && $ldos < $today) {
            return self::STATUS_PAST_LDOS;
        }
        if ($ldos && $ldos <= $horizon) {
            return self::STATUS_LDOS_SOON;
        }
        if ($eos && $eos <= $today) {
            return self::STATUS_PAST_EOS;
        }

        return self::STATUS_CURRENT;
    }

    public function windowMonths(): int
    {
        return $this->windowMonths;
    }
}
