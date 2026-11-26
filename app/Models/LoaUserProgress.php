<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaUserProgress extends Model
{
    protected $table = 'loa_user_progress';

    protected $fillable = ['user_id', 'loa_id', 'xp', 'missions_completed', 'is_active', 'chosen_by', 'activated_at'];

    protected $casts = [
        'is_active' => 'boolean',
        'activated_at' => 'datetime',
        'xp' => 'integer',
        'missions_completed' => 'integer',
    ];

    public function loa()
    {
        return $this->belongsTo(Loa::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
