<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Loa;
use App\Models\LoaMission;
use App\Models\LoaQuizQuestion;
use App\Models\LoaUserProgress;
use App\Services\ForceCompanionService;
use Illuminate\Http\Request;

/** COMPAGNONS DE FORCE : les 7 Loas, le compagnon actif, ses missions et la suggestion de LASÈV. */
class ForceCompanionController extends Controller
{
    public function __construct(private ForceCompanionService $service)
    {
    }

    /** GET /companions : accueil de la section (compagnons, compagnon du jour, missions). */
    public function index(Request $request)
    {
        $user = $request->user();
        $progress = $this->service->progressOf($user);
        $loas = Loa::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $active = $this->service->activeOf($user);

        return response()->json([
            'success' => true,
            'data' => [
                'tagline' => AppSetting::getValue('companions_tagline', ''),
                'principle' => AppSetting::getValue('companions_principle', ''),
                'hero_image_url' => Loa::publicMediaUrl(AppSetting::getValue('companions_hero_image')),
                'loas' => $loas->map(fn (Loa $l) => $this->present($l, $progress->get($l->id)))->values(),
                'active' => $active ? $this->presentActive($request, $active) : null,
                'levels' => $this->levels(),
            ],
        ]);
    }

    /** GET /companions/{slug} : fiche individuelle du Loa. */
    public function show(Request $request, string $slug)
    {
        $loa = $this->find($slug);
        $user = $request->user();
        $progress = LoaUserProgress::where('user_id', $user->id)->where('loa_id', $loa->id)->first();
        $done = $this->service->completedToday($user);

        return response()->json([
            'success' => true,
            'data' => $this->present($loa, $progress) + [
                'missions' => $loa->activeMissions()->get()->map(fn (LoaMission $m) => $this->presentMission($m, $done))->values(),
                'levels' => $this->levels(),
            ],
        ]);
    }

    /** POST /companions/{slug}/activate : choix manuel ou après suggestion. */
    public function activate(Request $request, string $slug)
    {
        $data = $request->validate(['chosen_by' => 'nullable|in:manual,suggestion']);
        $loa = $this->find($slug);
        $progress = $this->service->activate($request->user(), $loa, $data['chosen_by'] ?? 'manual');
        $progress->setRelation('loa', $loa);

        return response()->json([
            'success' => true,
            'message' => $loa->name . ' est maintenant ton compagnon actif.',
            'data' => $this->presentActive($request, $progress),
        ]);
    }

    /** GET /companions/today?minutes=15 : missions du jour du compagnon actif. */
    public function today(Request $request)
    {
        $active = $this->service->activeOf($request->user());
        return response()->json(['success' => true, 'data' => $active ? $this->presentActive($request, $active) : null]);
    }

    /** POST /companions/missions/{mission}/complete */
    public function complete(Request $request, LoaMission $mission)
    {
        try {
            $result = $this->service->complete($request->user(), $mission->load('loa'));
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }

        $before = $result['level_before'];
        $after = $result['level_after'];
        $leveledUp = $after['level'] > $before['level'];

        return response()->json([
            'success' => true,
            'message' => $leveledUp
                ? 'Niveau ' . $after['level'] . ' atteint avec ' . $mission->loa->name . ' : ' . $after['name'] . ' !'
                : 'Mission accomplie : +' . $result['xp_earned'] . ' points de force.',
            'data' => [
                'xp_earned' => $result['xp_earned'],
                'leveled_up' => $leveledUp,
                'level' => $after,
                'loa' => $this->present($mission->loa, $result['progress']),
            ],
        ]);
    }

    /** GET /companions/quiz : questions du mode « suggestion intelligente ». */
    public function quiz()
    {
        $questions = LoaQuizQuestion::with('answers')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'data' => $questions->map(fn (LoaQuizQuestion $q) => [
                'id' => $q->id,
                'question' => $q->question,
                'is_time_question' => $q->is_time_question,
                'answers' => $q->answers->map(fn ($a) => ['id' => $a->id, 'label' => $a->label, 'minutes' => $a->minutes])->values(),
            ])->values(),
        ]);
    }

    /** POST /companions/suggest {answers: [id, …]} */
    public function suggest(Request $request)
    {
        $data = $request->validate(['answers' => 'required|array|min:1|max:20', 'answers.*' => 'integer']);
        $result = $this->service->suggest(array_map('intval', $data['answers']));
        if (!$result) {
            return response()->json(['success' => false, 'message' => 'Aucun compagnon n\'est disponible pour le moment.'], 404);
        }

        $loa = $result['loa'];
        $progress = LoaUserProgress::where('user_id', $request->user()->id)->where('loa_id', $loa->id)->first();
        $done = $this->service->completedToday($request->user());

        return response()->json([
            'success' => true,
            'data' => [
                'title' => $loa->name . ' t\'accompagnera aujourd\'hui.',
                'reason' => $loa->suggestion_text ?: $loa->intro,
                'matched_answers' => $result['answers']->pluck('label')->values(),
                'minutes' => $result['minutes'],
                'loa' => $this->present($loa, $progress),
                'missions' => $this->service->todayMissions($request->user(), $loa, $result['minutes'])
                    ->map(fn (LoaMission $m) => $this->presentMission($m, $done))->values(),
            ],
        ]);
    }

    private function find(string $slug): Loa
    {
        return Loa::where('slug', $slug)->where('is_active', true)->firstOrFail();
    }

    private function levels(): array
    {
        return $this->service->levels()->map(fn ($l) => [
            'level' => $l->level, 'name' => $l->name, 'xp_required' => $l->xp_required, 'description' => $l->description,
        ])->values()->all();
    }

    private function present(Loa $loa, ?LoaUserProgress $progress): array
    {
        $level = $this->service->levelFor((int) ($progress?->xp ?? 0));
        $animationUnlocked = $loa->animation && $level['level'] >= $loa->animation_level;

        return [
            'id' => $loa->id,
            'slug' => $loa->slug,
            'name' => $loa->name,
            'forces' => $loa->forces,
            'intro' => $loa->intro,
            'main_force' => $loa->main_force,
            'domains' => $loa->domainList(),
            'color' => $loa->color,
            'symbolism' => $loa->symbolism,
            'main_mission' => $loa->main_mission,
            'card_text' => $loa->card_text,
            'image_url' => $loa->image_url,
            'animation_url' => $animationUnlocked ? $loa->animation_url : null,
            'animation_level' => $loa->animation ? $loa->animation_level : null,
            'progress' => [
                'xp' => (int) ($progress?->xp ?? 0),
                'missions_completed' => (int) ($progress?->missions_completed ?? 0),
                'is_active' => (bool) ($progress?->is_active ?? false),
                'level' => $level,
            ],
        ];
    }

    private function presentMission(LoaMission $m, array $doneToday): array
    {
        return [
            'id' => $m->id,
            'loa_id' => $m->loa_id,
            'title' => $m->title,
            'description' => $m->description,
            'category' => $m->category,
            'category_label' => LoaMission::CATEGORIES[$m->category] ?? $m->category,
            'duration_minutes' => $m->duration_minutes,
            'xp' => $m->xp,
            'done_today' => in_array($m->id, $doneToday, true),
        ];
    }

    /** Compagnon actif : message du jour et missions du jour, avec le décompte par catégorie. */
    private function presentActive(Request $request, LoaUserProgress $active): array
    {
        $user = $request->user();
        $minutes = $request->integer('minutes') ?: null;
        $done = $this->service->completedToday($user);
        $missions = $this->service->todayMissions($user, $active->loa, $minutes)
            ->map(fn (LoaMission $m) => $this->presentMission($m, $done))->values();

        $counts = $missions->groupBy('category')->map(fn ($list, $category) => [
            'category' => $category,
            'label' => LoaMission::CATEGORIES[$category] ?? $category,
            'done' => $list->where('done_today', true)->count(),
            'total' => $list->count(),
        ])->values();

        return [
            'loa' => $this->present($active->loa, $active),
            'since' => $active->activated_at?->toIso8601String(),
            'chosen_by' => $active->chosen_by,
            'message' => $this->service->motivation($user, $active->loa),
            'missions' => $missions,
            'counts' => $counts,
            'done' => $missions->where('done_today', true)->count(),
            'total' => $missions->count(),
        ];
    }
}
