<?php

namespace EolNetwork\LibreNMS\Models;

use Illuminate\Database\Eloquent\Model;

class EolPlan extends Model
{
    protected $table = 'eol_network_plans';

    protected $guarded = ['id'];

    protected $casts = ['target_date' => 'date'];

    public const DECISIONS = [
        'replace' => 'Replace',
        'extend' => 'Run past support',
        'retire' => 'Retire',
        'undecided' => 'Undecided',
    ];

    public const ICONS = ['replace' => 'fa-exchange', 'extend' => 'fa-clock-o', 'retire' => 'fa-power-off', 'undecided' => 'fa-question'];

    /** Where Save / Save & next may go: the plans list or a plan page, with a plain query string. */
    public static function safeReturn(?string $to): ?string
    {
        return $to !== null && preg_match('~^/plugin/eol-network/plans(/device/\d+)?(\?[A-Za-z0-9_=&%.+-]*)?$~D', $to) ? $to : null;
    }
}
