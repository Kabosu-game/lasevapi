<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArtReport extends Model
{
    protected $fillable = ['art_work_id', 'art_comment_id', 'user_id', 'reason', 'resolved_at'];

    protected $casts = ['resolved_at' => 'datetime'];

    public function work()
    {
        return $this->belongsTo(ArtWork::class, 'art_work_id');
    }

    public function comment()
    {
        return $this->belongsTo(ArtComment::class, 'art_comment_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
