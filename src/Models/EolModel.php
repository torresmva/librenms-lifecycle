<?php

namespace EolNetwork\LibreNMS\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A distinct (os, hardware) pair from LibreNMS and its eol.network match.
 */
class EolModel extends Model
{
    protected $table = 'eol_network_models';

    protected $guarded = ['id'];

    protected $casts = [
        'matched' => 'boolean',
        'matched_at' => 'datetime',
    ];

    /** True when the user can see at least one device reporting this (os, hardware). */
    public function visibleTo($user): bool
    {
        return \App\Models\Device::hasAccess($user)->where('os', $this->os)->whereRaw('TRIM(hardware) = ?', [$this->hardware])->exists();
    }
}
