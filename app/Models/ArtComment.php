<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArtComment extends Model
{
    protected $fillable = ['art_work_id', 'user_id', 'body', 'is_hidden'];

    protected $casts = ['is_hidden' => 'boolean'];

    public function work()
    {
        return $this->belongsTo(ArtWork::class, 'art_work_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reports()
    {
        return $this->hasMany(ArtReport::class);
    }
}
