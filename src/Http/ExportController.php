<?php

namespace EolNetwork\LibreNMS\Http;

use App\Models\Device;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Support\Csv;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One row per device, so the file can go straight into a refresh plan, a budget
 * sheet or a ticket import. Honors the page's window and status filter, and the
 * user's device permissions.
 */
class ExportController extends Controller
{
    public const COLUMNS = [
        'device_id', 'hostname', 'sysname', 'location', 'os', 'librenms_hardware', 'serial',
        'status', 'vendor', 'part_number', 'product_name', 'end_of_sale', 'end_of_sw_maintenance',
        'end_of_security_fixes', 'end_of_support', 'days_to_end_of_support',
        'kev_cve_count', 'match', 'eol_network_url', 'librenms_url',
    ];

    public const PLAN_COLUMNS = ['plan_decision', 'plan_successor', 'plan_target_date', 'plan_owner', 'plan_notes', 'plan_scope'];

    public function csv(Request $request): StreamedResponse
    {
        $s = Settings::make();
        $window = $request->query->getInt('window', 18);
        $plans = (bool) $s->get('plans_enabled');
        $fleet = new Fleet((array) $s->get('accept'), in_array($window, [6, 12, 18, 24, 36], true) ? $window : 18, $plans);
        $ids = Device::hasAccess($request->user())->select('devices.device_id');
        $rows = $fleet->devices($ids);

        $filter = $request->query->getString('status', '');
        $filter = isset(Fleet::LABELS[$filter]) ? $filter : ''; // also keeps the file name clean
        if ($filter !== '') {
            $rows = $rows->where('eol_status', $filter);
        }
        $rows = $rows->sortBy(fn ($r) => [$r->last_date_of_support ?? '9999-12-31', $r->hostname])->values();

        $today = Carbon::today();
        $name = 'librenms-lifecycle-' . $today->toDateString() . ($filter ? "-$filter" : '') . '.csv';

        return response()->streamDownload(function () use ($rows, $today, $plans) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it right
            fputcsv($out, $plans ? array_merge(self::COLUMNS, self::PLAN_COLUMNS) : self::COLUMNS);
            foreach ($rows as $r) {
                $ldos = $r->last_date_of_support;
                $plan = $r->plan;
                $planCols = $plans ? [
                    $plan ? (EolPlan::DECISIONS[$plan->decision] ?? $plan->decision) : 'No plan',
                    $plan?->successor, $plan?->target_date, $plan?->owner, $plan?->notes,
                    $plan ? ($r->device_plan ? 'device' : 'model') : null,
                ] : [];
                fputcsv($out, array_map([Csv::class, 'cell'], [
                    $r->device_id, $r->hostname, $r->sysName, $r->location, $r->os, $r->hardware, $r->serial,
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
