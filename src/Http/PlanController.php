<?php

namespace EolNetwork\LibreNMS\Http;

use EolNetwork\LibreNMS\Models\EolModel;
use EolNetwork\LibreNMS\Models\EolPlan;
use EolNetwork\LibreNMS\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Models\Device;

class PlanController extends Controller
{
    public function save(Request $request): RedirectResponse
    {
        abort_unless((bool) Settings::make()->get('plans_enabled'), 404);

        $v = $request->validate([
            'scope' => 'required|in:model,device',
            'model_id' => 'required_if:scope,model|nullable|integer',
            'device_id' => 'required_if:scope,device|nullable|integer',
            'action' => 'required|in:save,delete',
            'decision' => 'required_if:action,save|in:' . implode(',', array_keys(EolPlan::DECISIONS)),
            'successor' => 'nullable|string|max:191',
            'target_date' => 'nullable|date',
            'owner' => 'nullable|string|max:128',
            'notes' => 'nullable|string|max:5000',
            'compensating_control' => 'nullable|string|max:255',
            'approved_by' => 'nullable|string|max:128',
            'approved_at' => 'nullable|date',
            'return' => 'nullable|string|max:1000',
        ]);

        if ($v['scope'] === 'model') {
            $model = EolModel::findOrFail($v['model_id']);
            abort_unless($model->visibleTo($request->user()), 404);
            $key = ['model_id' => $model->id];
            $what = "every {$model->hardware}";
        } else {
            abort_unless(Device::hasAccess($request->user())->whereKey($v['device_id'])->exists(), 404);
            $key = ['device_id' => (int) $v['device_id']];
            $what = 'this device';
        }

        if ($v['action'] === 'delete') {
            EolPlan::where($key)->delete();

            \EolNetwork\LibreNMS\Support\DeviceLifecycle::markStale();
            return $this->done($v, "Plan removed for $what.");
        }

        EolPlan::updateOrCreate($key, [
            'decision' => $v['decision'],
            'successor' => $v['successor'] ?? null,
            'target_date' => $v['target_date'] ?? null,
            'owner' => $v['owner'] ?? null,
            'notes' => $v['notes'] ?? null,
            'compensating_control' => $v['compensating_control'] ?? null,
            'approved_by' => $v['approved_by'] ?? null,
            'approved_at' => $v['approved_at'] ?? null,
            'reviewed_at' => now(), // every save counts as a review of the plan
            'updated_by' => mb_substr((string) ($request->user()->username ?? 'admin'), 0, 64),
        ]);

        \EolNetwork\LibreNMS\Support\DeviceLifecycle::markStale();
        return $this->done($v, "Plan saved for $what.");
    }

    /** Go where the form asked (Save & next, back to the list), but only to a plans page. */
    private function done(array $v, string $msg): RedirectResponse
    {
        $to = EolPlan::safeReturn($v['return'] ?? null);

        return ($to ? redirect(url($to)) : back())->with('eol_status', $msg);
    }
}
