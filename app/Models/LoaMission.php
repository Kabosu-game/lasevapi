<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaMission extends Model
{
    public const CATEGORIES = [
        'body' => 'Corps',
        'mind' => 'Esprit',
        'creativity' => 'Créativité',
        'personal' => 'Personnel',
    ];

    public const DURATIONS = [5 => '5 minutes', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 heure'];

    protected $fillable = ['loa_id', 'title', 'description', 'category', 'duration_minutes', 'xp', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'duration_minutes' => 'integer',
        'xp' => 'integer',
        'sort_order' => 'integer',
    ];

    public function loa()
    {
        return $this->belongsTo(Loa::class);
    }
}
