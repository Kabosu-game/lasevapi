<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Loa;
use App\Models\LoaLevel;
use App\Models\LoaMission;
use App\Models\LoaMissionCompletion;
use App\Models\LoaQuizAnswer;
use App\Models\LoaUserProgress;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * COMPAGNONS DE FORCE : choix du compagnon, missions du jour, progression et suggestion.
 * La suggestion est volontairement simple : elle additionne les réponses du questionnaire
 * qui orientent vers chaque compagnon (réglées dans l'admin), sans prétendre analyser la personne.
 */
class ForceCompanionService
{
    private ?Collection $levels = null;

    /** @return Collection<int,LoaLevel> */
    public function levels(): Collection
    {
        return $this->levels ??= LoaLevel::orderBy('xp_required')->orderBy('level')->get();
    }

    /** Niveau atteint pour un total de points, avec la progression vers le suivant. */
    public function levelFor(int $xp): array
    {
        $levels = $this->levels();
        $current = $levels->filter(fn (LoaLevel $l) => $l->xp_required <= $xp)->last() ?? $levels->first();
        $next = $levels->first(fn (LoaLevel $l) => $l->xp_required > $xp);
        $from = $current?->xp_required ?? 0;
        $to = $next?->xp_required;

        return [
            'level' => $current?->level ?? 1,
            'name' => $current?->name ?? '',
            'description' => $current?->description,
            'xp' => $xp,
            'level_xp' => $from,
            'next_level_xp' => $to,
            'next_level_name' => $next?->name,
            'progress' => $to === null ? 1.0 : round(($xp - $from) / max(1, $to - $from), 3),
            'is_max' => $to === null,
        ];
    }

    /** @return Collection<int,LoaUserProgress> progression de l'utilisateur, par compagnon */
    public function progressOf(User $user): Collection
    {
        return LoaUserProgress::where('user_id', $user->id)->get()->keyBy('loa_id');
    }

    public function activeOf(User $user): ?LoaUserProgress
    {
        return LoaUserProgress::with('loa')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereHas('loa', fn ($q) => $q->where('is_active', true))
            ->first();
    }

    /** Un seul compagnon actif à la fois ; la progression des autres est conservée. */
    public function activate(User $user, Loa $loa, string $chosenBy = 'manual'): LoaUserProgress
    {
        return DB::transaction(function () use ($user, $loa, $chosenBy) {
            LoaUserProgress::where('user_id', $user->id)->where('loa_id', '!=', $loa->id)->update(['is_active' => false]);
            $progress = LoaUserProgress::firstOrNew(['user_id' => $user->id, 'loa_id' => $loa->id]);
            $progress->is_active = true;
            $progress->chosen_by = in_array($chosenBy, ['manual', 'suggestion'], true) ? $chosenBy : 'manual';
            $progress->activated_at = now();
            $progress->save();
            return $progress;
        });
    }

    public function missionsPerDay(): int
    {
        return max(1, min(10, (int) AppSetting::getValue('companions_missions_per_day', 3)));
    }

    /**
     * Missions du jour du compagnon : toujours les mêmes pour une journée donnée, variées
     * (une catégorie après l'autre) et adaptées au temps disponible s'il est indiqué.
     *
     * @return Collection<int,LoaMission>
     */
    public function todayMissions(User $user, Loa $loa, ?int $minutes = null): Collection
    {
        $missions = $loa->activeMissions()->get();
        if ($minutes) {
            $fitting = $missions->filter(fn (LoaMission $m) => $m->duration_minutes <= $minutes);
            $missions = $fitting->isNotEmpty() ? $fitting : $missions->sortBy('duration_minutes')->take(1);
        }

        $seed = $user->id . '|' . now()->toDateString() . '|' . $loa->id;
        $shuffled = $missions->sortBy(fn (LoaMission $m) => crc32($seed . '|' . $m->id))->values();

        // Une mission de chaque catégorie avant d'en reprendre une deuxième.
        $byCategory = $shuffled->groupBy('category')->map->values();
        $picked = collect();
        for ($round = 0; $picked->count() < $this->missionsPerDay() && $round < 20; $round++) {
            foreach (array_keys(LoaMission::CATEGORIES) as $category) {
                $mission = $byCategory->get($category)?->get($round);
                if ($mission && $picked->count() < $this->missionsPerDay()) {
                    $picked->push($mission);
                }
            }
            if ($byCategory->every(fn ($list) => $list->count() <= $round + 1)) {
                break;
            }
        }
        return $picked;
    }

    /** @return list<int> missions déjà accomplies aujourd'hui */
    public function completedToday(User $user): array
    {
        return LoaMissionCompletion::where('user_id', $user->id)
            ->whereDate('completed_on', now()->toDateString())
            ->pluck('loa_mission_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Valide une mission (une fois par jour) et fait progresser le compagnon concerné.
     *
     * @return array{progress: LoaUserProgress, xp_earned: int, level_before: array, level_after: array}
     */
    public function complete(User $user, LoaMission $mission): array
    {
        if (!$mission->is_active || !$mission->loa?->is_active) {
            throw new \RuntimeException('Cette mission n\'est plus proposée.');
        }

        $already = LoaMissionCompletion::where('user_id', $user->id)->where('loa_mission_id', $mission->id)
            ->whereDate('completed_on', now()->toDateString())->exists();
        if ($already) {
            throw new \RuntimeException('Tu as déjà accompli cette mission aujourd\'hui. Reviens demain !');
        }

        return DB::transaction(function () use ($user, $mission) {
            try {
                LoaMissionCompletion::create([
                    'user_id' => $user->id,
                    'loa_mission_id' => $mission->id,
                    'loa_id' => $mission->loa_id,
                    'completed_on' => now()->toDateString(),
                    'xp_earned' => $mission->xp,
                ]);
            } catch (QueryException) {
                throw new \RuntimeException('Tu as déjà accompli cette mission aujourd\'hui. Reviens demain !');
            }

            $progress = LoaUserProgress::firstOrNew(['user_id' => $user->id, 'loa_id' => $mission->loa_id]);
            $before = $this->levelFor((int) $progress->xp);
            $progress->xp = (int) $progress->xp + $mission->xp;
            $progress->missions_completed = (int) $progress->missions_completed + 1;
            if (!$progress->exists && !$this->activeOf($user)) {
                // Première mission sans compagnon actif : ce compagnon devient le sien.
                $progress->is_active = true;
                $progress->chosen_by = 'manual';
                $progress->activated_at = now();
            }
            $progress->save();

            return [
                'progress' => $progress,
                'xp_earned' => $mission->xp,
                'level_before' => $before,
                'level_after' => $this->levelFor($progress->xp),
            ];
        });
    }

    /**
     * Suggestion à partir des réponses : chaque réponse donne des points (son poids) aux compagnons
     * vers lesquels elle oriente ; en cas d'égalité, l'ordre défini dans l'admin départage.
     *
     * @param list<int> $answerIds
     * @return array{loa: Loa, minutes: ?int, answers: Collection}|null
     */
    public function suggest(array $answerIds): ?array
    {
        $answers = LoaQuizAnswer::with('question')->whereIn('id', $answerIds)->get()
            ->filter(fn (LoaQuizAnswer $a) => $a->question?->is_active);
        $loas = Loa::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        if ($loas->isEmpty()) {
            return null;
        }

        $scores = $loas->mapWithKeys(fn (Loa $l) => [$l->id => 0]);
        foreach ($answers as $answer) {
            foreach ((array) $answer->loa_ids as $loaId) {
                if ($scores->has((int) $loaId)) {
                    $scores[(int) $loaId] += max(1, $answer->weight);
                }
            }
        }

        $best = $loas->sortBy([
            fn (Loa $a, Loa $b) => $scores[$b->id] <=> $scores[$a->id],
            fn (Loa $a, Loa $b) => [$a->sort_order, $a->id] <=> [$b->sort_order, $b->id],
        ])->first();

        $minutes = $answers->first(fn (LoaQuizAnswer $a) => $a->question->is_time_question && $a->minutes)?->minutes;
        $matched = $answers->filter(fn (LoaQuizAnswer $a) => in_array($best->id, array_map('intval', (array) $a->loa_ids), true))->values();

        return ['loa' => $best, 'minutes' => $minutes, 'answers' => $matched];
    }

    /** Message de motivation du jour (le même toute la journée), personnalisé avec le prénom. */
    public function motivation(User $user, Loa $loa): ?string
    {
        $messages = $loa->messageList();
        if (!$messages) {
            return $loa->main_mission;
        }
        $message = $messages[crc32($user->id . '|' . now()->toDateString()) % count($messages)];

        $name = trim((string) $user->name);
        $first = ($name === '' || $name === 'Membre LASÈV') ? '' : preg_split('/\s+/', $name)[0];
        if ($first === '') {
            $message = preg_replace('/\{prenom\}\s*,?\s*/u', '', $message);
            return mb_strtoupper(mb_substr($message, 0, 1)) . mb_substr($message, 1);
        }
        return str_replace('{prenom}', $first, $message);
    }
}
