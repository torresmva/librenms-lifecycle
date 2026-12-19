<?php

namespace EolNetwork\LibreNMS\Hooks;

use App\Plugins\Hooks\MenuEntryHook;
use EolNetwork\LibreNMS\Support\Guard;
use EolNetwork\LibreNMS\Support\Settings;

class Menu extends MenuEntryHook
{
    public string $view = 'menu';

    public function data(array $settings = []): array
    {
        return Guard::run(fn () => ['plansEnabled' => (bool) Settings::make()->get('plans_enabled')], ['plansEnabled' => false]);
    }
}
