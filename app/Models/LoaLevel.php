<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaLevel extends Model
{
    protected $fillable = ['level', 'name', 'xp_required', 'description'];

    protected $casts = ['level' => 'integer', 'xp_required' => 'integer'];
}
