<?php

namespace EolNetwork\LibreNMS\Hooks;

use EolNetwork\LibreNMS\Support\Guard;

use App\Models\Device;
use App\Plugins\Hooks\DeviceOverviewHook;
use EolNetwork\LibreNMS\Support\Fleet;
use EolNetwork\LibreNMS\Support\Settings;

class DeviceOverview extends DeviceOverviewHook
{
    public string $view = 'device-overview';

    public function data(Device $device, array $settings = []): array
    {
        return Guard::run(fn () => $this->build($device), ['device' => $device, 'row' => null, 'status' => null, 'labels' => [], 'configured' => true, 'canAdmin' => false]);
    }

    private function build(Device $device): array
    {
        $s = Settings::make();
        $fleet = new Fleet((array) $s->get('accept'), 18, (bool) $s->get('plans_enabled'));
        $row = $fleet->devices([$device->device_id])->first();

        return [
            'device' => $device,
            'row' => $row,
            'status' => $row?->eol_status,
            'labels' => Fleet::LABELS,
            'configured' => $s->hasApiKey(),
            'plansEnabled' => (bool) $s->get('plans_enabled'),
            'canAdmin' => (bool) auth()->user()?->can('plugin.admin'),
        ];
    }
}
