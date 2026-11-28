<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Niveau ou récompense de « Mes performances », atteint à partir d'un seuil. */
class FitnessMilestone extends Model
{
    public const KINDS = ['level' => 'Niveau', 'badge' => 'Récompense'];

    public const METRICS = [
        'sessions' => 'Séances réalisées',
        'minutes' => 'Minutes d\'entraînement',
        'streak' => 'Jours d\'affilée',
        'programs' => 'Programmes terminés',
    ];

    protected $fillable = ['kind', 'metric', 'threshold', 'name', 'description', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'threshold' => 'integer', 'sort_order' => 'integer'];
}
