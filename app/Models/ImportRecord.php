<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRecord extends Model
{
    protected $fillable = [
        'title',
        'first_name',
        'last_name',
        'add1',
        'add2',
        'postcode',
        'phone',
        'email',
        'dob',
        'epc_data',
        'epc_status',
        'epc_fetched_at',
    ];

    protected $casts = [
        'dob' => 'date',
        'epc_data' => 'array',
        'epc_fetched_at' => 'datetime',
    ];

    /** Required fields for import (only postcode). */
    public static function requiredFields(): array
    {
        return ['postcode'];
    }

    /**
     * Target fields for CSV mapping (db column => label).
     */
    public static function targetFields(): array
    {
        return [
            'title' => 'title',
            'first_name' => 'first_name',
            'last_name' => 'last_name',
            'add1' => 'add1',
            'add2' => 'add2',
            'postcode' => 'postcode',
            'phone' => 'phone',
            'email' => 'email',
            'dob' => 'dob',
        ];
    }
}
