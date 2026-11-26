<?php

namespace App\Models;

use App\Models\Concerns\HasPublicMedia;
use Illuminate\Database\Eloquent\Model;

/** Profil créatif d'un membre : pseudonyme, présentation et avatar de son portfolio. */
class ArtProfile extends Model
{
    use HasPublicMedia;

    protected $fillable = ['user_id', 'pseudonym', 'bio', 'avatar'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return self::publicMediaUrl($this->avatar);
    }
}
