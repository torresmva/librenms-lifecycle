<?php

namespace EolNetwork\LibreNMS\Http;

use App\Models\Device;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Support\Csv;
use EolNetwork\LibreNMS\Support\DeviceList;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One row per device, so the file can go straight into a refresh plan, a budget
 * sheet, a ticket import or an audit file. Honours the page's filters and the
 * user's device permissions.
 */
class ExportController extends Controller
{
    public const COLUMNS = [
        'device_id', 'hostname', 'sysname', 'location', 'os', 'librenms_hardware', 'chassis_part', 'serial',
        'status', 'vendor', 'part_number', 'product_name', 'end_of_sale', 'end_of_sw_maintenance',
        'end_of_security_fixes', 'end_of_support', 'days_to_end_of_support',
        'kev_cve_count', 'match', 'eol_network_url', 'librenms_url',
    ];

    public const PLAN_COLUMNS = ['plan_decision', 'plan_successor', 'plan_target_date', 'plan_owner', 'plan_notes', 'plan_scope',
        'plan_approved_by', 'plan_approved_on', 'plan_compensating_controls', 'plan_last_reviewed'];

    /** Overview export (status filter) or, with `scope`, exactly the rows of the plans list. */
    public function csv(Request $request): StreamedResponse
    {
        $s = Settings::make();
        $plans = (bool) $s->get('plans_enabled');
        $f = DeviceList::filters($request->query->all());
        $rows = $this->devices($request, (int) $f['window'], $plans);

        if ($request->query->has('scope')) {
            $rows = DeviceList::filter($rows->whereIn('eol_status', [Fleet::STATUS_PAST_LDOS, Fleet::STATUS_LDOS_SOON, Fleet::STATUS_PAST_EOS, Fleet::STATUS_CURRENT]), $f);
            $suffix = $f['scope'] === 'as_of' ? "{$f['milestone']}-by-{$f['asof']}" : $f['scope'];
        } else {
            $filter = $request->query->getString('status', '');
            $suffix = isset(Fleet::LABELS[$filter]) ? $filter : ''; // also keeps the file name clean
            $rows = ($suffix !== '' ? $rows->where('eol_status', $suffix) : $rows)
                ->sortBy(fn ($r) => [$r->last_date_of_support ?? '9999-12-31', $r->hostname])->values();
        }

        return $this->stream($rows, $plans, 'librenms-lifecycle-' . Carbon::today()->toDateString() . ($suffix ? "-$suffix" : '') . '.csv');
    }

    /** The yearly review file: every device past or near end of support, with its plan and sign-off. */
    public function review(Request $request): StreamedResponse
    {
        $f = DeviceList::filters(['window' => $request->query->get('window')]);
        $rows = DeviceList::filter($this->devices($request, (int) $f['window'], true), $f);

        return $this->stream($rows, true, 'lifecycle-review-' . Carbon::today()->toDateString() . '.csv');
    }

    private function devices(Request $request, int $window, bool $plans): Collection
    {
        return (new Fleet((array) Settings::make()->get('accept'), $window, $plans))
            ->devices(Device::hasAccess($request->user())->select('devices.device_id'));
    }

    private function stream(Collection $rows, bool $plans, string $name): StreamedResponse
    {
        $today = Carbon::today();
        $date = fn ($d) => $d ? substr((string) $d, 0, 10) : null;

        return response()->streamDownload(function () use ($rows, $today, $plans, $date) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it right
            fputcsv($out, $plans ? array_merge(self::COLUMNS, self::PLAN_COLUMNS) : self::COLUMNS);
            foreach ($rows as $r) {
                $ldos = $r->last_date_of_support;
                $plan = $r->plan;
                $planCols = $plans ? [
                    $plan ? (EolPlan::DECISIONS[$plan->decision] ?? $plan->decision) : 'No plan',
                    $plan?->successor, $date($plan?->target_date), $plan?->owner, $plan?->notes,
                    $plan ? ($r->device_plan ? 'device' : 'model') : null,
                    $plan?->approved_by ?? null, $date($plan?->approved_at ?? null), $plan?->compensating_control ?? null, $date($plan?->reviewed_at ?? null),
                ] : [];
                fputcsv($out, array_map([Csv::class, 'cell'], [
                    $r->device_id, $r->hostname, $r->sysName, $r->location, $r->os, $r->hardware, $r->chassis_model, $r->serial,
                    Fleet::LABELS[$r->eol_status] ?? $r->eol_status,
                    $r->vendor_slug, $r->product_id, $r->product_name,
                    $r->end_of_sale_date, $r->end_of_sw_maintenance_date, $r->end_of_vuln_security_support_date, $ldos,
                    $ldos ? $today->diffInDays(Carbon::parse($ldos), false) : null,
                    $r->product_id ? (int) $r->kev_count : null,
                    $r->override_mode === 'pin' ? 'override' : ($r->override_mode === 'ignore' ? 'not tracked' : ($r->product_id ? $r->confidence : null)),
                    $r->url, url('device/' . $r->device_id),
                    ...$planCols,
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
