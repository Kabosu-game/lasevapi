<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaQuizQuestion extends Model
{
    protected $fillable = ['question', 'is_time_question', 'sort_order', 'is_active'];

    protected $casts = ['is_time_question' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    public function answers()
    {
        return $this->hasMany(LoaQuizAnswer::class)->orderBy('sort_order')->orderBy('id');
    }
}
