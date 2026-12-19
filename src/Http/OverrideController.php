<?php

namespace EolNetwork\LibreNMS\Http;

use EolNetwork\LibreNMS\Console\SyncCommand;
use EolNetwork\LibreNMS\Models\EolModel;
use EolNetwork\LibreNMS\Support\QueryBuilder;
use EolNetwork\LibreNMS\Support\Settings;
use EolNetwork\LibreNMS\Api\EolApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/**
 * Part overrides apply to every device with the same (os, hardware): the unit the
 * plugin matches on. A pinned part is checked against eol.network straight away
 * (one lookup) so the admin sees the result, or the error, at once.
 */
class OverrideController extends Controller
{
    public function save(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'model_id' => 'required|integer',
            'mode' => 'required|in:pin,ignore,clear',
            'part' => 'nullable|required_if:mode,pin|string|max:255',
            'vendor' => 'nullable|string|max:64',
        ]);
        $row = EolModel::findOrFail($v['model_id']);
        abort_unless($row->visibleTo($request->user()), 404);
        \EolNetwork\LibreNMS\Support\DeviceLifecycle::markStale(); // overrides change which devices have confirmed data
        $who = mb_substr((string) ($request->user()->username ?? 'admin'), 0, 64);

        if ($v['mode'] === 'clear') {
            $row->update(['override_mode' => null, 'override_vendor_slug' => null, 'override_product_id' => null, 'override_error' => null,
                'override_by' => $who, 'override_at' => Carbon::now(), 'matched_at' => null]);

            return back()->with('eol_status', "Override removed for {$row->hardware}; it will be matched again on the next sync.");
        }

        if ($v['mode'] === 'ignore') {
            $row->update(['override_mode' => 'ignore', 'override_vendor_slug' => null, 'override_product_id' => null, 'override_error' => null,
                'override_by' => $who, 'override_at' => Carbon::now()]);

            return back()->with('eol_status', "{$row->hardware} is no longer tracked.");
        }

        $parsed = QueryBuilder::parseOverride((string) $v['part'], $v['vendor'] ?? null);
        if (! $parsed) {
            return back()->with('eol_error', 'Enter a part number or an eol.network product link.');
        }
        $row->update(['override_mode' => 'pin', 'override_vendor_slug' => $parsed['vendor'], 'override_product_id' => $parsed['product_id'],
            'override_error' => null, 'override_by' => $who, 'override_at' => Carbon::now(), 'matched_at' => null]);

        $s = Settings::make();
        if (($key = $s->apiKey()) === null) {
            return back()->with('eol_status', "Override saved for {$row->hardware}; it is looked up once a key is set.");
        }
        if (SyncCommand::budgetLeft($s) < 1) {
            return back()->with('eol_status', "Override saved for {$row->hardware}; today's lookup budget is used up, so it is looked up on a later sync.");
        }
        try {
            SyncCommand::syncer($s, $key, 1)->pinNow($row);
        } catch (EolApiException $e) {
            return back()->with('eol_error', "Override saved, but the lookup failed: {$e->getMessage()}. It is retried on the next sync.");
        }
        $row->refresh();

        return $row->override_error
            ? back()->with('eol_error', $row->override_error . '. Check the part number, or paste the product link from eol.network.')
            : back()->with('eol_status', "{$row->hardware} now uses {$row->override_vendor_slug} {$row->override_product_id}.");
    }
}
