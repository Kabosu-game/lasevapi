<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Une création publiée (ou gardée en brouillon) dans LASÈV ART. */
class ArtWork extends Model
{
    use HasPublicMedia;

    public const MEDIA_TYPES = [
        'photo' => 'Photo',
        'drawing' => 'Dessin',
        'video' => 'Vidéo',
        'audio' => 'Audio',
        'text' => 'Texte',
    ];

    public const STATUSES = [
        'draft' => 'Brouillon',
        'pending' => 'En attente de validation',
        'published' => 'Publiée',
        'hidden' => 'Masquée',
    ];

    protected $fillable = [
        'user_id', 'title', 'description', 'media_type', 'media', 'text_content', 'art_category_id',
        'art_challenge_id', 'art_activity_id', 'status', 'is_featured', 'published_at', 'likes_count', 'comments_count',
    ];

    protected $casts = [
        'media' => 'array',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'likes_count' => 'integer',
        'comments_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->belongsTo(ArtCategory::class, 'art_category_id');
    }

    public function challenge()
    {
        return $this->belongsTo(ArtChallenge::class, 'art_challenge_id');
    }

    public function activity()
    {
        return $this->belongsTo(ArtActivity::class, 'art_activity_id');
    }

    public function collaborators()
    {
        return $this->belongsToMany(User::class, 'art_work_collaborators')->withTimestamps();
    }

    public function comments()
    {
        return $this->hasMany(ArtComment::class);
    }

    public function reports()
    {
        return $this->hasMany(ArtReport::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    /** @return list<string> */
    public function mediaUrls(): array
    {
        return array_values(array_filter(array_map(fn ($p) => self::publicMediaUrl($p), (array) $this->media)));
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /** L'auteur ou un collaborateur. */
    public function isAuthor(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function shareUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/art/oeuvres/' . $this->id;
    }
}
