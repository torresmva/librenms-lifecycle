<?php

namespace EolNetwork\LibreNMS\Http;

use App\Models\Device;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;
use EolNetwork\LibreNMS\Support\VendorHint;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The fleet in numbers: lifecycle share, KEV exposure, plan coverage, what is coming due, where. */
class SummaryController extends Controller
{
    /** share buckets, most urgent first; everything without confirmed lifecycle data is "unknown" */
    public const BUCKETS = [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON, Fleet::STATUS_PAST_EOS, Fleet::STATUS_CURRENT, 'unknown'];

    public function index(Request $request): View
    {
        $s = Settings::make();
        $window = $request->query->getInt('window', 18);
        $window = in_array($window, [6, 12, 18, 24, 36], true) ? $window : 18;
        $plans = (bool) $s->get('plans_enabled');
        $devices = (new Fleet((array) $s->get('accept'), $window, $plans))
            ->devices(Device::hasAccess($request->user())->select('devices.device_id'));
        $bucket = fn ($d) => in_array($d->eol_status, self::BUCKETS, true) ? $d->eol_status : 'unknown';
        $known = $devices->filter(fn ($d) => $bucket($d) !== 'unknown');
        $atRisk = $devices->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON]);
        $today = Carbon::today();

        // end of support by quarter, the next eight quarters
        $quarters = [];
        for ($i = 0, $q = $today->copy()->firstOfQuarter(); $i < 8; $i++, $q->addQuarter()) {
            $quarters[$q->year . ' Q' . $q->quarter] = 0;
        }
        foreach ($known as $d) {
            if ($d->last_date_of_support && ($ld = Carbon::parse($d->last_date_of_support))->gte($today)) {
                $k = $ld->year . ' Q' . $ld->quarter;
                if (isset($quarters[$k])) {
                    $quarters[$k]++;
                }
            }
        }

        return view('eol-network::summary', [
            'window' => $window,
            'total' => $devices->count(),
            'share' => self::share($devices, $bucket),
            'kev' => (object) [
                'devices' => $known->where('kev_exposed', 1)->count(),
                'known' => $known->count(),
                'models' => $known->where('kev_exposed', 1)->unique(fn ($d) => $d->vendor_slug . '/' . $d->product_id)->count(),
            ],
            'plan' => $plans ? (object) [
                'atRisk' => $atRisk->count(),
                'planned' => $atRisk->whereNotNull('plan')->count(),
                'approved' => $atRisk->filter(fn ($d) => ! empty($d->plan->approved_by ?? null))->count(),
                'decisions' => collect(EolPlan::DECISIONS)->map(fn ($l, $k) => $atRisk->filter(fn ($d) => $d->plan?->decision === $k)->count()),
                'overdue' => $atRisk->filter(fn ($d) => $d->plan?->target_date && Carbon::parse($d->plan->target_date)->lt($today))->count(),
            ] : null,
            'pastSupport' => $devices->where('eol_status', Fleet::STATUS_PAST_LDOS)->count(),
            'quarters' => $quarters,
            'byLocation' => self::breakdown($devices, $bucket, fn ($d) => $d->location ?: 'No location'),
            'byVendor' => self::breakdown($devices, $bucket, fn ($d) => Fleet::vendorName($d->vendor_slug ?: VendorHint::for($d->os))),
            'labels' => Fleet::LABELS + ['unknown' => 'No lifecycle data'],
            'plansEnabled' => $plans,
            'configured' => $s->hasApiKey(),
        ]);
    }

    /** @return array<string, int> devices per bucket, in BUCKETS order */
    private static function share(Collection $devices, callable $bucket): array
    {
        $counts = $devices->countBy($bucket);

        return array_map(fn ($b) => (int) ($counts[$b] ?? 0), array_combine(self::BUCKETS, self::BUCKETS));
    }

    /** the ten groups with the most devices past or near end of support */
    private static function breakdown(Collection $devices, callable $bucket, callable $key): Collection
    {
        return $devices->groupBy($key)
            ->map(fn ($g, $name) => (object) ['name' => $name, 'total' => $g->count(), 'share' => self::share($g, $bucket)])
            ->sortBy(fn ($r) => [-($r->share[Fleet::STATUS_PAST_LDOS] + $r->share[Fleet::STATUS_LDOS_SOON]), -$r->total, $r->name])
            ->take(10)
            ->values();
    }
}
