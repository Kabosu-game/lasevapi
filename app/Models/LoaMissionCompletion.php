<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaMissionCompletion extends Model
{
    protected $fillable = ['user_id', 'loa_mission_id', 'loa_id', 'completed_on', 'xp_earned'];

    protected $casts = ['completed_on' => 'date', 'xp_earned' => 'integer'];

    public function mission()
    {
        return $this->belongsTo(LoaMission::class, 'loa_mission_id');
    }
}
