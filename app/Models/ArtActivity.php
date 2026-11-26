<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Activité de l'espace « Créer » : un exercice ou une mission créative proposée par LASÈV. */
class ArtActivity extends Model
{
    protected $fillable = ['title', 'emoji', 'mission', 'art_category_id', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function category()
    {
        return $this->belongsTo(ArtCategory::class, 'art_category_id');
    }
}
