<?php

namespace EolNetwork\LibreNMS\Models;

use Illuminate\Database\Eloquent\Model;

class EolRun extends Model
{
    protected $table = 'eol_network_runs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
