<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

class ArtCategory extends Model
{
    use HasPublicMedia;

    protected $fillable = ['name', 'slug', 'description', 'image', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function works()
    {
        return $this->hasMany(ArtWork::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->image);
    }
}
