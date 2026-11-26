<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoaQuizAnswer extends Model
{
    protected $fillable = ['loa_quiz_question_id', 'label', 'loa_ids', 'weight', 'minutes', 'sort_order'];

    protected $casts = ['loa_ids' => 'array', 'weight' => 'integer', 'minutes' => 'integer', 'sort_order' => 'integer'];

    public function question()
    {
        return $this->belongsTo(LoaQuizQuestion::class, 'loa_quiz_question_id');
    }
}
