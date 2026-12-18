<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Earthquake extends Model
{
    /**
     * Attributes that are mass assignable.
     */
    protected $fillable = [
        'usgs_id',
        'magnitude',
        'place',
        'latitude',
        'longitude',
        'depth',
        'occurred_at',
        'usgs_updated_at',
        'tsunami',
        'significance',
        'status',
        'url',
    ];

    protected function casts(): array
    {
        return [
            'magnitude' => 'decimal:2',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'depth' => 'decimal:3',
            'occurred_at' => 'immutable_datetime',
            'usgs_updated_at' => 'immutable_datetime',
            'tsunami' => 'boolean',
            'significance' => 'integer',
        ];
    }
}
