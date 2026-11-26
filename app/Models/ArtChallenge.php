<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

/** Défi créatif (souvent hebdomadaire) : une raison de créer, puis une exposition des œuvres reçues. */
class ArtChallenge extends Model
{
    use HasPublicMedia;

    protected $fillable = [
        'number', 'title', 'theme', 'subtitle', 'description', 'image', 'starts_at', 'ends_at', 'is_collaborative', 'is_published',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'is_collaborative' => 'boolean',
        'is_published' => 'boolean',
        'number' => 'integer',
    ];

    public function works()
    {
        return $this->hasMany(ArtWork::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->image);
    }

    /** upcoming | open | ended */
    public function getStatusAttribute(): string
    {
        $today = now()->startOfDay();
        if ($this->starts_at && $today->lt($this->starts_at)) {
            return 'upcoming';
        }
        if ($this->ends_at && $today->gt($this->ends_at)) {
            return 'ended';
        }
        return 'open';
    }

    public function label(): string
    {
        return $this->number ? 'Défi #' . str_pad((string) $this->number, 3, '0', STR_PAD_LEFT) : 'Défi';
    }
}
