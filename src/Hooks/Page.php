<?php

namespace EolNetwork\LibreNMS\Hooks;

use EolNetwork\LibreNMS\Support\Guard;

use App\Models\Device;
use App\Plugins\Hooks\PageHook;
use EolNetwork\LibreNMS\Models\EolRun;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;

class Page extends PageHook
{
    public string $view = 'page';

    public const WINDOWS = [6, 12, 18, 24, 36];

    public function data(array $settings = []): array
    {
        return Guard::run(fn () => $this->build(), ['title' => 'eol.network lifecycle']);
    }

    private function build(): array
    {
        $request = request();
        $s = Settings::make();
        $window = $request->query->getInt('window', 18);
        if (! in_array($window, self::WINDOWS, true)) {
            $window = 18;
        }
        $plansEnabled = (bool) $s->get('plans_enabled');
        $fleet = new Fleet((array) $s->get('accept'), $window, $plansEnabled);

        $user = $request->user();
        $ids = Device::hasAccess($user)->select('devices.device_id');
        $devices = $fleet->devices($ids);

        $counts = $devices->countBy('eol_status');
        $definite = [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON, Fleet::STATUS_PAST_EOS, Fleet::STATUS_CURRENT];
        $models = fn ($g) => $g->unique('model_id')->map(fn ($d) => (object) [
            'id' => $d->model_id, 'hardware' => trim($d->hardware),
            'mode' => $d->override_mode, 'part' => $d->override_product_id, 'vendor' => $d->override_vendor_slug ?: $d->vendor_slug ?: $d->auto_vendor_slug,
        ])->values();

        $byProduct = $devices->whereIn('eol_status', $definite)
            ->groupBy(fn ($d) => $d->vendor_slug . '/' . $d->product_id)
            ->map(fn ($g) => (object) [
                'first' => $g->first(),
                'devices' => $g->sortBy('hostname')->values(),
                'status' => $g->first()->eol_status,
                'models' => $models($g),
                'override' => $g->contains(fn ($d) => $d->override_mode === 'pin'),
                'ownPlans' => $g->whereNotNull('device_plan')->count(),
                'unplanned' => $g->whereNull('plan')->count(),
            ]);
        $order = array_flip($definite);
        $byProduct = $byProduct->sort(fn ($a, $b) => [$order[$a->status], $a->first->last_date_of_support ?? '9999', $a->first->end_of_sale_date ?? '9999']
            <=> [$order[$b->status], $b->first->last_date_of_support ?? '9999', $b->first->end_of_sale_date ?? '9999'])->values();

        $filter = $request->query->getString('status', '');
        if ($filter !== '' && isset(Fleet::LABELS[$filter])) {
            $byProduct = $byProduct->where('status', $filter)->values();
        }

        // per LibreNMS model: no record, a guess, a broken override, or not tracked
        $attention = $devices->whereIn('eol_status', [Fleet::STATUS_POSSIBLE, Fleet::STATUS_UNCONFIRMED, Fleet::STATUS_OVERRIDE_BAD, Fleet::STATUS_NO_DATES, Fleet::STATUS_UNMATCHED, Fleet::STATUS_NOT_COVERED, Fleet::STATUS_IGNORED])
            ->groupBy('model_id')
            ->map(fn ($g) => (object) ['row' => $g->first(), 'status' => $g->first()->eol_status, 'count' => $g->count()])
            ->sortBy(fn ($x) => [array_search($x->status, ['possible', 'unconfirmed', 'override_bad', 'no_dates', 'unmatched', 'not_covered', 'ignored']), -$x->count])
            ->values();

        return [
            'title' => 'eol.network lifecycle',
            'window' => $window,
            'windows' => self::WINDOWS,
            'filter' => $filter,
            'total' => $devices->count(),
            'counts' => $counts,
            'kevDevices' => $devices->where('kev_exposed', 1)->whereIn('eol_status', $definite)->count(),
            'byProduct' => $byProduct,
            'attention' => $attention,
            'plansEnabled' => $plansEnabled,
            'unplannedAtRisk' => $plansEnabled ? $devices->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON])->whereNull('plan')->count() : 0,
            'exportUrl' => url('plugin/eol-network/export.csv') . '?' . http_build_query(array_filter(['window' => $window, 'status' => $filter])),
            'labels' => Fleet::LABELS,
            'configured' => $s->hasApiKey(),
            'canAdmin' => (bool) $user?->can('plugin.admin'),
            'syncRequested' => $s->syncRequestedAt(),
            'lastRun' => EolRun::query()->where('trigger', '!=', 'override')->latest('started_at')->first(),
        ];
    }
}
