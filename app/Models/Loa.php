<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

/** Un compagnon de force (Loa) : une force que l'utilisateur apprend à développer en lui-même. */
class Loa extends Model
{
    use HasPublicMedia;

    protected $fillable = [
        'slug', 'name', 'forces', 'intro', 'main_force', 'domains', 'color', 'symbolism', 'main_mission',
        'card_text', 'suggestion_text', 'messages', 'image', 'animation', 'animation_level', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'animation_level' => 'integer',
        'sort_order' => 'integer',
    ];

    public function missions()
    {
        return $this->hasMany(LoaMission::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeMissions()
    {
        return $this->missions()->where('is_active', true);
    }

    public function getImageUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->image);
    }

    public function getAnimationUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->animation);
    }

    /** @return list<string> */
    public function domainList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->domains))));
    }

    /** @return list<string> */
    public function messageList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->messages))));
    }
}
