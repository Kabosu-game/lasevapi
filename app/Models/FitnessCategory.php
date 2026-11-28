<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

/** Espace sportif du Fitness Center (Sport à la maison, Yoga, Vélo sur place…). */
class FitnessCategory extends Model
{
    use HasPublicMedia;

    protected $fillable = ['key', 'name', 'description', 'image', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function getImageUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->image);
    }
}
