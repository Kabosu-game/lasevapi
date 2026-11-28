<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\FitnessCategory;
use App\Models\FitnessLesson;
use App\Models\FitnessMilestone;
use App\Models\FitnessProgram;
use App\Models\FitnessSession;
use Illuminate\Http\Request;

class FitnessController extends Controller
{
    /** GET /fitness/programs?category=yoga&level=debutant&duration=21 */
    public function programs(Request $request)
    {
        $query = FitnessProgram::where('is_published', true)->withCount('lessons');
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->filled('level')) {
            $query->where('level', $request->query('level'));
        }
        if ($request->filled('duration')) {
            $query->where('duration_days', (int) $request->query('duration'));
        }
        $programs = $query->orderBy('sort_order')->orderBy('id')->get();

        // Leçons déjà réalisées par l'utilisateur, par programme.
        $done = $this->completedLessonIds($request);
        $byProgram = FitnessLesson::whereIn('id', $done)->pluck('fitness_program_id')->countBy();
        $programs->each(fn ($p) => $p->setAttribute('completed_lessons', (int) ($byProgram[$p->id] ?? 0)));

        return response()->json(['success' => true, 'data' => $programs]);
    }

    /** GET /fitness/programs/{program} : leçons organisées par jour. */
    public function program(Request $request, FitnessProgram $program)
    {
        abort_unless($program->is_published, 404);
        $done = $this->completedLessonIds($request)->flip();
        $program->load('lessons');
        $program->lessons->each(fn ($l) => $l->setAttribute('completed', $done->has($l->id)));
        return response()->json(['success' => true, 'data' => $program]);
    }

    /** POST /fitness/sessions : enregistre une séance réalisée. */
    public function storeSession(Request $request)
    {
        $data = $request->validate([
            'lesson_id' => 'required|integer|exists:fitness_lessons,id',
            'duration_minutes' => 'nullable|integer|min:1|max:600',
        ]);
        $lesson = FitnessLesson::findOrFail($data['lesson_id']);

        $session = FitnessSession::create([
            'user_id' => $request->user()->id,
            'fitness_lesson_id' => $lesson->id,
            'duration_minutes' => $data['duration_minutes'] ?? $lesson->duration_minutes,
            'completed_at' => now(),
        ]);

        return response()->json(['success' => true, 'data' => $session, 'stats' => $this->stats($request)], 201);
    }

    /** GET /fitness/sessions : historique et progression personnelle. */
    public function sessions(Request $request)
    {
        $sessions = FitnessSession::with('lesson.program:id,title,category,level,duration_days')
            ->where('user_id', $request->user()->id)
            ->latest('completed_at')
            ->limit(200)
            ->get();
        return response()->json(['success' => true, 'data' => $sessions, 'stats' => $this->stats($request)]);
    }

    /**
     * GET /fitness/overview : accueil du Fitness Center (textes de l'admin, espaces sportifs,
     * progression générale, niveau et récompenses).
     */
    public function overview(Request $request)
    {
        $settings = AppSetting::where('group', 'fitness')->pluck('value', 'key');
        $counts = FitnessProgram::where('is_published', true)->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');

        $categories = FitnessCategory::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->values()
            ->map(fn (FitnessCategory $c, $i) => [
                'key' => $c->key,
                'number' => $i + 1,
                'name' => $c->name,
                'description' => $c->description,
                'image_url' => $c->image_url,
                'programs_count' => (int) ($counts[$c->key] ?? 0),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'texts' => [
                    'title' => (string) ($settings['fitness_title'] ?? ''),
                    'subtitle' => (string) ($settings['fitness_subtitle'] ?? ''),
                    'tagline' => (string) ($settings['fitness_tagline'] ?? ''),
                    'intro' => (string) ($settings['fitness_intro'] ?? ''),
                ],
                'categories' => $categories,
                'stats' => $this->stats($request),
            ],
        ]);
    }

    private function completedLessonIds(Request $request)
    {
        return FitnessSession::where('user_id', $request->user()->id)->distinct()->pluck('fitness_lesson_id');
    }

    /** @return array<string,int> */
    private function stats(Request $request): array
    {
        $base = FitnessSession::where('user_id', $request->user()->id);
        $days = (clone $base)->selectRaw('DATE(completed_at) as d')->distinct()->orderByDesc('d')->pluck('d')
            ->map(fn ($d) => substr((string) $d, 0, 10))->all();

        // Série : jours consécutifs jusqu'à aujourd'hui (ou hier).
        $streak = 0;
        $cursor = now()->startOfDay();
        if ($days && $days[0] !== $cursor->toDateString()) {
            $cursor->subDay();
        }
        foreach ($days as $d) {
            if ($d !== $cursor->toDateString()) {
                break;
            }
            $streak++;
            $cursor->subDay();
        }

        // Progression générale : leçons réalisées dans les programmes commencés.
        $done = $this->completedLessonIds($request);
        $doneByProgram = FitnessLesson::whereIn('id', $done)->pluck('fitness_program_id')->countBy();
        $totals = FitnessLesson::whereIn('fitness_program_id', $doneByProgram->keys())
            ->selectRaw('fitness_program_id, count(*) as n')->groupBy('fitness_program_id')->pluck('n', 'fitness_program_id');
        $programsCompleted = $totals->filter(fn ($n, $id) => $n > 0 && ($doneByProgram[$id] ?? 0) >= $n)->count();
        $overall = $totals->sum() > 0 ? round($doneByProgram->sum() / $totals->sum(), 3) : 0.0;

        $stats = [
            'total_sessions' => (clone $base)->count(),
            'total_minutes' => (int) (clone $base)->sum('duration_minutes'),
            'active_days' => count($days),
            'current_streak' => $streak,
            'best_streak' => $this->bestStreak($days),
            'this_week' => (clone $base)->where('completed_at', '>=', now()->startOfWeek())->count(),
            'programs_completed' => $programsCompleted,
            'overall_progress' => min(1.0, (float) $overall),
        ];

        return $stats + $this->milestones($stats);
    }

    /** Plus longue série de jours consécutifs (les récompenses de série restent acquises). */
    private function bestStreak(array $days): int
    {
        $best = 0;
        $run = 0;
        $previous = null;
        foreach (array_reverse($days) as $d) {
            $run = ($previous && \Illuminate\Support\Carbon::parse($previous)->addDay()->toDateString() === $d) ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $d;
        }
        return $best;
    }

    /** Niveau atteint et récompenses (définis dans l'admin). */
    private function milestones(array $stats): array
    {
        $value = fn (FitnessMilestone $m) => match ($m->metric) {
            'minutes' => $stats['total_minutes'],
            'streak' => $stats['best_streak'],
            'programs' => $stats['programs_completed'],
            default => $stats['total_sessions'],
        };
        $all = FitnessMilestone::where('is_active', true)->orderBy('threshold')->orderBy('sort_order')->get();

        $levels = $all->where('kind', 'level')->values();
        $reached = $levels->filter(fn ($m) => $value($m) >= $m->threshold);
        $current = $reached->last();
        $next = $levels->first(fn ($m) => $value($m) < $m->threshold);
        $levelNumber = $current ? $levels->search(fn ($m) => $m->id === $current->id) + 1 : 0;

        return [
            'level' => $current ? [
                'number' => $levelNumber,
                'name' => $current->name,
                'description' => $current->description,
            ] : null,
            'next_level' => $next ? [
                'number' => $levelNumber + 1,
                'name' => $next->name,
                'metric' => $next->metric,
                'threshold' => $next->threshold,
                'current' => $value($next),
            ] : null,
            'badges' => $all->where('kind', 'badge')->sortBy('sort_order')->values()->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'description' => $m->description,
                'metric' => $m->metric,
                'threshold' => $m->threshold,
                'current' => min($value($m), $m->threshold),
                'earned' => $value($m) >= $m->threshold,
            ])->all(),
        ];
    }
}
