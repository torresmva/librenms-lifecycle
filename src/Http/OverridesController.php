<?php

namespace EolNetwork\LibreNMS\Http;

use App\Models\Device;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;
use EolNetwork\LibreNMS\Support\VendorHint;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Every LibreNMS model (os + hardware) the user can see, with its match and its override. */
class OverridesController extends Controller
{
    /** statuses where a human decision helps, shown first */
    public const ATTENTION = [Fleet::STATUS_OVERRIDE_BAD, Fleet::STATUS_POSSIBLE, Fleet::STATUS_UNCONFIRMED, Fleet::STATUS_NO_DATES, Fleet::STATUS_UNMATCHED, Fleet::STATUS_NOT_COVERED];

    public const SHOW = ['attention' => 'Needs attention', 'overridden' => 'Overridden', 'all' => 'All models'];

    public function index(Request $request): View
    {
        $s = Settings::make();
        $models = (new Fleet((array) $s->get('accept'), 18, false))
            ->devices(Device::hasAccess($request->user())->select('devices.device_id'))
            ->whereNotNull('model_id')
            ->groupBy('model_id')
            ->map(fn ($g) => (object) [
                'row' => $r = $g->first(),
                'status' => $r->eol_status,
                'devices' => $g->sortBy('hostname')->values(),
                // the matched vendor, else the one LibreNMS's OS implies
                'vendor' => $r->override_vendor_slug ?: ($r->vendor_slug ?: ($r->auto_vendor_slug ?: VendorHint::for($r->os))),
            ]);

        $show = $request->query->getString('show', '');
        $show = isset(self::SHOW[$show]) ? $show : ($models->contains(fn ($m) => in_array($m->status, self::ATTENTION, true)) ? 'attention' : 'all');
        $q = mb_strtolower(trim($request->query->getString('q', '')));
        $order = array_flip(self::ATTENTION);

        $rows = $models
            ->filter(fn ($m) => match ($show) {
                'attention' => in_array($m->status, self::ATTENTION, true),
                'overridden' => (bool) $m->row->override_mode,
                default => true,
            })
            ->filter(fn ($m) => $q === '' || str_contains(mb_strtolower(implode(' ', [$m->vendor, $m->row->hardware, $m->row->os, $m->row->query, $m->row->product_id, $m->row->override_product_id])), $q))
            ->sortBy(fn ($m) => [$order[$m->status] ?? 9, -$m->devices->count(), $m->row->hardware])
            ->values();

        return view('eol-network::overrides', [
            'rows' => $rows,
            'choices' => $models->sortBy(fn ($m) => [Fleet::vendorName($m->vendor), mb_strtolower($m->row->hardware)])->values(),
            'show' => $show,
            'q' => $q,
            'counts' => [
                'attention' => $models->filter(fn ($m) => in_array($m->status, self::ATTENTION, true))->count(),
                'overridden' => $models->filter(fn ($m) => (bool) $m->row->override_mode)->count(),
                'all' => $models->count(),
            ],
            'labels' => Fleet::LABELS,
            'canAdmin' => (bool) $request->user()?->can('plugin.admin'),
            'configured' => $s->hasApiKey(),
            'plansEnabled' => (bool) $s->get('plans_enabled'),
        ]);
    }
}
