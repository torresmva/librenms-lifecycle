<?php

namespace EolNetwork\LibreNMS\Http;

use App\Models\Device;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lifecycle plans: a dense list to work through, and a page per device to decide on.
 * Only devices with confirmed lifecycle data are listed (exact/prefix or override).
 */
class PlansController extends Controller
{
    public const SCOPES = [
        'attention' => 'Past or ending support',
        'past_support' => 'Past end of support',
        'support_ending' => 'Support ending',
        'past_sale' => 'End of sale',
        'all' => 'All with lifecycle data',
    ];

    public const PLAN_FILTERS = [
        '' => 'Any plan state',
        'none' => 'No plan',
        'planned' => 'Has a plan',
        'replace' => 'Replace',
        'extend' => 'Run past support',
        'retire' => 'Retire',
        'undecided' => 'Undecided',
    ];

    public function index(Request $request): View
    {
        [$fleet, $filters] = $this->setup($request);
        $all = $this->devices($fleet, $request);
        $rows = $this->filter($all, $filters);

        return view('eol-network::plans.index', [
            'rows' => $rows,
            'filters' => $filters,
            'scopes' => self::SCOPES,
            'planFilters' => self::PLAN_FILTERS,
            'labels' => Fleet::LABELS,
            'decisions' => EolPlan::DECISIONS,
            'vendors' => $all->pluck('vendor_slug')->filter()->unique()->sort()->values(),
            'window' => $fleet->windowMonths(),
            'unplanned' => $rows->whereNull('plan')->count(),
            'listQuery' => http_build_query(array_filter($filters)),
            'canEdit' => (bool) $request->user()?->can('plugin.admin'),
            'configured' => Settings::make()->hasApiKey(),
            'today' => Carbon::today(),
        ]);
    }

    public function device(Request $request, int $device): View
    {
        [$fleet, $filters] = $this->setup($request);
        $all = $this->devices($fleet, $request);
        $row = $all->firstWhere('device_id', $device);
        abort_unless($row, 404);

        $siblings = $row->model_id ? $all->where('model_id', $row->model_id)->where('device_id', '!=', $device)->sortBy('hostname')->values() : collect();
        $list = $this->filter($all, $filters)->values();
        $pos = $list->search(fn ($r) => $r->device_id === $device);
        $next = $pos === false ? $list->first(fn ($r) => $r->plan === null && $r->device_id !== $device)
            : ($list->slice($pos + 1)->first(fn ($r) => $r->plan === null) ?? $list->slice($pos + 1)->first());

        $cves = [];
        if ($row->product_id) {
            $cves = (array) json_decode((string) DB::table('eol_network_products')->where('vendor_slug', $row->vendor_slug)
                ->where('product_id', $row->product_id)->value('kev_cve_ids'), true);
        }

        return view('eol-network::plans.device', [
            'row' => $row,
            'siblings' => $siblings,
            'next' => $next,
            'position' => $pos === false ? null : $pos + 1,
            'listCount' => $list->count(),
            'listQuery' => http_build_query(array_filter($filters)),
            'labels' => Fleet::LABELS,
            'decisions' => EolPlan::DECISIONS,
            'cves' => array_values(array_filter($cves, 'is_string')),
            'canEdit' => (bool) $request->user()?->can('plugin.admin'),
        ]);
    }

    /** @return array{0: Fleet, 1: array<string, string>} */
    private function setup(Request $request): array
    {
        $s = Settings::make();
        abort_unless((bool) $s->get('plans_enabled'), 404);
        $window = $request->query->getInt('window', 18);
        $window = in_array($window, [6, 12, 18, 24, 36], true) ? $window : 18;
        $scope = $request->query->getString('scope', 'attention');

        return [new Fleet((array) $s->get('accept'), $window, true), [
            'scope' => isset(self::SCOPES[$scope]) ? $scope : 'attention',
            'plan' => array_key_exists($request->query->getString('plan', ''), self::PLAN_FILTERS) ? $request->query->getString('plan', '') : '',
            'vendor' => $request->query->getString('vendor', ''),
            'q' => trim($request->query->getString('q', '')),
            'window' => (string) $window,
        ]];
    }

    private function devices(Fleet $fleet, Request $request): Collection
    {
        return $fleet->devices(Device::hasAccess($request->user())->select('devices.device_id'))
            ->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON, Fleet::STATUS_PAST_EOS, Fleet::STATUS_CURRENT])
            ->values();
    }

    private function filter(Collection $rows, array $f): Collection
    {
        $rows = match ($f['scope']) {
            'attention' => $rows->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON]),
            'all' => $rows,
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
                $r->hostname, $r->sysName, $r->display, $r->location, $r->hardware, $r->product_id, $r->vendor_slug, $r->plan->owner ?? '', $r->plan->successor ?? '',
            ])), $q));
        }

        return $rows->sortBy(fn ($r) => [$r->last_date_of_support ?? '9999-12-31', $r->end_of_sale_date ?? '9999-12-31', $r->hostname])->values();
    }
}
