<?php

namespace EolNetwork\LibreNMS\Http;

use EolNetwork\LibreNMS\Support\DeviceLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/** Adds the plugin's alert rules to LibreNMS, disabled, for an admin to review and enable. */
class AlertRulesController extends Controller
{
    public function store(): RedirectResponse
    {
        $added = DeviceLifecycle::createRules();

        return back()->with('eol_status', $added
            ? "$added alert " . ($added === 1 ? 'rule' : 'rules') . ' added, disabled. Review and enable them in Alerts > Alert Rules.'
            : 'The alert rules are already in LibreNMS.');
    }
}
