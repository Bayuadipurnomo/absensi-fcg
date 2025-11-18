<?php

namespace AppModels;

use IlluminateDatabaseEloquentModel;

class Attendance extends Model
{
    protected $fillable = [
        'user_id', 'checked_at', 'lat', 'lng', 
        'distance_m', 'is_within_geofence'
    ];

    protected $casts = [
        'checked_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}