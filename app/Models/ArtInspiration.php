<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

/** Contenu de l'espace « Inspiration » choisi par l'équipe. */
class ArtInspiration extends Model
{
    use HasPublicMedia;

    protected $fillable = ['title', 'body', 'author', 'image', 'link', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function getImageUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->image);
    }
}
