<?php

namespace EolNetwork\LibreNMS\Models;

use Illuminate\Database\Eloquent\Model;

class EolProduct extends Model
{
    protected $table = 'eol_network_products';

    protected $guarded = ['id'];

    protected $casts = [
        'end_of_sale_date' => 'date',
        'end_of_sw_maintenance_date' => 'date',
        'end_of_vuln_security_support_date' => 'date',
        'last_date_of_support' => 'date',
        'kev_exposed' => 'boolean',
        'kev_cve_ids' => 'array',
        'kev_checked_at' => 'datetime',
    ];
}
