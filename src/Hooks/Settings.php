<?php

namespace EolNetwork\LibreNMS\Hooks;

use EolNetwork\LibreNMS\Support\Guard;

use App\Plugins\Hooks\SettingsHook;
use EolNetwork\LibreNMS\Models\EolRun;
use EolNetwork\LibreNMS\Support\Settings as Store;

class Settings extends SettingsHook
{
    public string $view = 'settings';

    public function data(array $settings = []): array
    {
        return Guard::run(fn () => $this->build(), ['settings' => []]);
    }

    private function build(): array
    {
        $s = Store::make();
        $all = $s->all();
        unset($all['api_key']);

        return [
            'settings' => [], // the LibreNMS wrapper @includes with this; keep the key out of the view
            'opts' => $all,
            'keyHint' => $s->keyHint(),
            'syncRequested' => $s->syncRequestedAt(),
            'runs' => EolRun::query()->latest('started_at')->limit(10)->get(),
            'alertRules' => \EolNetwork\LibreNMS\Support\DeviceLifecycle::existingRules(),
        ];
    }
}
