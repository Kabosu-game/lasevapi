<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ArtActivity;
use App\Models\ArtCategory;
use App\Models\ArtChallenge;
use App\Models\ArtComment;
use App\Models\ArtInspiration;
use App\Models\ArtProfile;
use App\Models\ArtReport;
use App\Models\ArtWork;
use App\Models\User;
use App\Services\ArtService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** LASÈV ART : galerie communautaire, défis créatifs, profils créatifs et interactions. */
class ArtController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(private ArtService $art)
    {
    }

    // ----- Accueil créatif -----

    /** GET /art/home */
    public function home(Request $request)
    {
        $user = $request->user();
        $settings = AppSetting::where('group', 'art')->pluck('value', 'key');

        $challenges = ArtChallenge::where('is_published', true)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->withCount(['works' => fn ($q) => $q->published()])
            ->orderBy('starts_at')->orderBy('id')->limit(6)->get();

        $categories = ArtCategory::where('is_active', true)
            ->withCount(['works' => fn ($q) => $q->published()])
            ->orderBy('sort_order')->orderBy('id')->get();

        $featured = ArtWork::published()->where('is_featured', true)->latest('published_at')->limit(8)->get();
        $recent = ArtWork::published()->latest('published_at')->limit(8)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'texts' => [
                    'tagline' => (string) ($settings['art_tagline'] ?? ''),
                    'subtitle' => (string) ($settings['art_subtitle'] ?? ''),
                    'intro' => (string) ($settings['art_intro'] ?? ''),
                    'space_create' => (string) ($settings['art_space_create'] ?? ''),
                    'space_gallery' => (string) ($settings['art_space_gallery'] ?? ''),
                    'space_community' => (string) ($settings['art_space_community'] ?? ''),
                    'space_inspiration' => (string) ($settings['art_space_inspiration'] ?? ''),
                ],
                'challenges' => $challenges->map(fn ($c) => $this->art->presentChallenge($c, $user))->values(),
                'categories' => $categories->map(fn (ArtCategory $c) => $this->presentCategory($c))->values(),
                'activities' => $this->activities(),
                'featured' => $this->art->presentWorks($featured, $user),
                'recent' => $this->art->presentWorks($recent, $user),
                'inspirations' => $this->inspirations(),
                'me' => $this->myStats($user),
                'requires_approval' => $this->art->requiresApproval(),
            ],
        ]);
    }

    /** GET /art/categories, /art/activities, /art/inspirations */
    public function categories()
    {
        $categories = ArtCategory::where('is_active', true)->withCount(['works' => fn ($q) => $q->published()])
            ->orderBy('sort_order')->orderBy('id')->get();
        return response()->json(['success' => true, 'data' => $categories->map(fn ($c) => $this->presentCategory($c))->values()]);
    }

    public function inspiration(Request $request)
    {
        $featured = ArtWork::published()->where('is_featured', true)->latest('published_at')->limit(30)->get();
        return response()->json([
            'success' => true,
            'data' => [
                'inspirations' => $this->inspirations(),
                'featured' => $this->art->presentWorks($featured, $request->user()),
            ],
        ]);
    }

    // ----- Galerie -----

    /**
     * GET /art/works?scope=discover|recent|featured|following|favorites|mine|drafts|collaborations
     *     &category=&challenge=&creator=&type=&page=
     */
    public function works(Request $request)
    {
        $user = $request->user();
        $scope = $request->query('scope', 'discover');
        $query = ArtWork::query();

        switch ($scope) {
            case 'mine':
                $query->where('user_id', $user->id)->latest('updated_at');
                break;
            case 'drafts':
                $query->where('user_id', $user->id)->where('status', 'draft')->latest('updated_at');
                break;
            case 'collaborations':
                $query->whereHas('collaborators', fn ($q) => $q->where('users.id', $user->id))
                    ->whereIn('status', ['published', 'pending'])->latest('updated_at');
                break;
            case 'favorites':
                $query->published()
                    ->join('art_favorites', fn ($j) => $j->on('art_favorites.art_work_id', '=', 'art_works.id')->where('art_favorites.user_id', $user->id))
                    ->select('art_works.*')->orderByDesc('art_favorites.created_at');
                break;
            case 'following':
                $followed = DB::table('art_follows')->where('follower_id', $user->id)->pluck('creator_id');
                $query->published()->where(fn ($q) => $q->whereIn('user_id', $followed)
                    ->orWhereHas('collaborators', fn ($c) => $c->whereIn('users.id', $followed)))
                    ->latest('published_at');
                break;
            case 'featured':
                $query->published()->where('is_featured', true)->latest('published_at');
                break;
            case 'recent':
                $query->published()->latest('published_at');
                break;
            default:
                // Découvrir : un ordre mélangé qui change chaque jour, pour que chaque création ait sa chance.
                $seed = (int) now()->format('z') + 1;
                $query->published()->orderByRaw('((art_works.id * 7919 + ?) % 10007)', [$seed * 104729 % 10007]);
        }

        if ($request->filled('category')) {
            $query->where('art_category_id', $request->integer('category'));
        }
        if ($request->filled('challenge')) {
            $query->where('art_challenge_id', $request->integer('challenge'));
        }
        if ($request->filled('type') && array_key_exists($request->query('type'), ArtWork::MEDIA_TYPES)) {
            $query->where('media_type', $request->query('type'));
        }
        if ($request->filled('creator')) {
            $creator = $request->integer('creator');
            $query->where(fn ($q) => $q->where('user_id', $creator)
                ->orWhereHas('collaborators', fn ($c) => $c->where('users.id', $creator)));
        }

        $page = $query->paginate(self::PER_PAGE);

        return response()->json([
            'success' => true,
            'data' => $this->art->presentWorks(collect($page->items()), $user),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /art/works/{work} : détail, commentaires et autres créations de l'auteur. */
    public function show(Request $request, ArtWork $work)
    {
        $user = $request->user();
        $this->ensureVisible($work, $user);

        $comments = $work->comments()->with('user:id,name')->where('is_hidden', false)->latest()->limit(100)->get()->reverse();
        $this->art->preloadProfiles($comments->pluck('user_id'));
        $more = ArtWork::published()->where('user_id', $work->user_id)->where('id', '!=', $work->id)->latest('published_at')->limit(6)->get();

        return response()->json([
            'success' => true,
            'data' => $this->art->presentWorks(collect([$work]), $user)[0] + [
                'comments' => $comments->map(fn ($c) => $this->art->presentComment($c, $user, $work))->values(),
                'more_from_author' => $this->art->presentWorks($more, $user),
                'following_author' => DB::table('art_follows')->where('follower_id', $user->id)->where('creator_id', $work->user_id)->exists(),
            ],
        ]);
    }

    /** POST /art/works (multipart) : enregistre une création, en brouillon ou soumise à la galerie. */
    public function store(Request $request)
    {
        $data = $this->validateWork($request, null);
        $user = $request->user();

        $work = DB::transaction(function () use ($request, $data, $user) {
            $work = new ArtWork(['user_id' => $user->id, 'status' => 'draft', 'media' => []]);
            $this->fill($work, $request, $data);
            $work->save();
            $this->syncCollaborators($work, $data['collaborators'] ?? [], $user);
            return $work;
        });

        return response()->json([
            'success' => true,
            'message' => $this->statusMessage($work),
            'data' => $this->art->presentWorks(collect([$work->fresh()]), $user)[0],
        ], 201);
    }

    /** POST /art/works/{work} (multipart) : modifie une création de l'auteur. */
    public function update(Request $request, ArtWork $work)
    {
        $user = $request->user();
        abort_unless($work->user_id === $user->id, 403, 'Seul l\'auteur peut modifier cette création.');
        if ($work->status === 'hidden') {
            return response()->json(['success' => false, 'message' => 'Cette création a été masquée par l\'équipe LASÈV et ne peut plus être modifiée.'], 409);
        }

        $data = $this->validateWork($request, $work);
        DB::transaction(function () use ($request, $data, $work, $user) {
            $this->fill($work, $request, $data);
            $work->save();
            if ($request->has('collaborators')) {
                $this->syncCollaborators($work, $data['collaborators'] ?? [], $user);
            }
        });

        return response()->json([
            'success' => true,
            'message' => $this->statusMessage($work),
            'data' => $this->art->presentWorks(collect([$work->fresh()]), $user)[0],
        ]);
    }

    /** DELETE /art/works/{work} */
    public function destroy(Request $request, ArtWork $work)
    {
        abort_unless($work->user_id === $request->user()->id, 403, 'Seul l\'auteur peut supprimer cette création.');
        $this->deleteFiles($work->media);
        $work->delete();
        return response()->json(['success' => true, 'message' => 'Création supprimée.']);
    }

    /** POST /art/works/{work}/leave : un collaborateur se retire d'une création. */
    public function leave(Request $request, ArtWork $work)
    {
        $work->collaborators()->detach($request->user()->id);
        return response()->json(['success' => true, 'message' => 'Tu ne fais plus partie des collaborateurs de cette création.']);
    }

    // ----- Interactions -----

    /** POST /art/works/{work}/like : apprécier (ou retirer son appréciation). */
    public function like(Request $request, ArtWork $work)
    {
        $this->ensurePublished($work);
        $liked = $this->art->toggle('art_likes', ['art_work_id' => $work->id, 'user_id' => $request->user()->id]);
        $this->art->refreshCounts($work);
        return response()->json(['success' => true, 'data' => ['liked' => $liked, 'likes_count' => $work->likes_count]]);
    }

    /** POST /art/works/{work}/favorite */
    public function favorite(Request $request, ArtWork $work)
    {
        $this->ensurePublished($work);
        $favorited = $this->art->toggle('art_favorites', ['art_work_id' => $work->id, 'user_id' => $request->user()->id]);
        return response()->json([
            'success' => true,
            'message' => $favorited ? 'Ajoutée à tes favoris.' : 'Retirée de tes favoris.',
            'data' => ['favorited' => $favorited],
        ]);
    }

    /** POST /art/works/{work}/comments */
    public function comment(Request $request, ArtWork $work)
    {
        $this->ensurePublished($work);
        $data = $request->validate(['body' => 'required|string|min:1|max:1000']);
        $comment = ArtComment::create(['art_work_id' => $work->id, 'user_id' => $request->user()->id, 'body' => trim($data['body'])]);
        $this->art->refreshCounts($work);

        return response()->json([
            'success' => true,
            'data' => $this->art->presentComment($comment->load('user:id,name'), $request->user(), $work) + ['comments_count' => $work->comments_count],
        ], 201);
    }

    /** DELETE /art/comments/{comment} : par son auteur ou par l'auteur de l'œuvre. */
    public function deleteComment(Request $request, ArtComment $comment)
    {
        $user = $request->user();
        $work = $comment->work;
        abort_unless($comment->user_id === $user->id || $work?->user_id === $user->id, 403);
        $comment->delete();
        if ($work) {
            $this->art->refreshCounts($work);
        }
        return response()->json(['success' => true, 'data' => ['comments_count' => $work?->comments_count ?? 0]]);
    }

    /** POST /art/works/{work}/report et /art/comments/{comment}/report */
    public function report(Request $request, ?ArtWork $work = null, ?ArtComment $comment = null)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $user = $request->user();
        $workId = $work?->id ?? $comment?->art_work_id;

        $already = ArtReport::where('user_id', $user->id)->whereNull('resolved_at')
            ->where('art_work_id', $workId)->where('art_comment_id', $comment?->id)->exists();
        if (!$already) {
            ArtReport::create([
                'art_work_id' => $workId, 'art_comment_id' => $comment?->id, 'user_id' => $user->id, 'reason' => $data['reason'] ?? null,
            ]);
        }
        return response()->json(['success' => true, 'message' => 'Merci. L\'équipe LASÈV va examiner ce signalement.']);
    }

    public function reportComment(Request $request, ArtComment $comment)
    {
        return $this->report($request, null, $comment);
    }

    // ----- Communauté : créateurs et profils -----

    /** GET /art/creators?q=&sort=discover|new|active&page= : explorer les talents. */
    public function creators(Request $request)
    {
        $user = $request->user();
        $query = $this->art->creatorsQuery()->where('users.id', '!=', $user->id);

        if ($q = trim((string) $request->query('q'))) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            $query->where(fn ($w) => $w->where('users.name', 'like', $like)
                ->orWhereExists(fn ($s) => $s->from('art_profiles')->whereColumn('art_profiles.user_id', 'users.id')->where('pseudonym', 'like', $like)));
        }

        switch ($request->query('sort', 'discover')) {
            case 'new':
                $query->orderByDesc(DB::raw('(select min(published_at) from art_works where art_works.user_id = users.id and status = \'published\')'));
                break;
            case 'active':
                // Participation (défis relevés), jamais la popularité.
                $query->orderByDesc(DB::raw('(select count(distinct art_challenge_id) from art_works where art_works.user_id = users.id and status = \'published\')'));
                break;
            case 'following':
                $query->whereIn('users.id', DB::table('art_follows')->where('follower_id', $user->id)->pluck('creator_id'));
                break;
            default:
                $seed = (int) now()->format('z') + 1;
                $query->orderByRaw('((users.id * 7919 + ?) % 10007)', [$seed * 104729 % 10007]);
        }

        $page = $query->select('users.id', 'users.name')->paginate(self::PER_PAGE);
        $users = collect($page->items());
        $this->art->preloadProfiles($users->pluck('id'));
        $following = DB::table('art_follows')->where('follower_id', $user->id)->whereIn('creator_id', $users->pluck('id'))->pluck('creator_id')->map(fn ($v) => (int) $v)->all();

        return response()->json([
            'success' => true,
            'data' => $users->map(fn (User $u) => $this->art->creator($u) + $this->art->creatorStats($u) + [
                'following' => in_array($u->id, $following, true),
                'preview' => ArtWork::published()->where('user_id', $u->id)->whereIn('media_type', ['photo', 'drawing'])
                    ->latest('published_at')->limit(3)->get()->flatMap(fn ($w) => array_slice($w->mediaUrls(), 0, 1))->values(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /art/creators/{user} : profil créatif (portfolio) d'un membre. */
    public function creator(Request $request, User $user)
    {
        $viewer = $request->user();
        $works = ArtWork::published()->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereHas('collaborators', fn ($c) => $c->where('users.id', $user->id)))
            ->latest('published_at')->limit(60)->get();

        return response()->json([
            'success' => true,
            'data' => $this->art->creator($user) + $this->art->creatorStats($user) + [
                'is_me' => $viewer->id === $user->id,
                'following' => DB::table('art_follows')->where('follower_id', $viewer->id)->where('creator_id', $user->id)->exists(),
                'works' => $this->art->presentWorks($works, $viewer),
            ],
        ]);
    }

    /** POST /art/creators/{user}/follow : suivre un créateur (ou ne plus le suivre). */
    public function follow(Request $request, User $user)
    {
        $viewer = $request->user();
        if ($viewer->id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Tu ne peux pas te suivre toi-même.'], 409);
        }
        $following = $this->art->toggle('art_follows', ['follower_id' => $viewer->id, 'creator_id' => $user->id]);
        return response()->json([
            'success' => true,
            'data' => ['following' => $following, 'followers_count' => DB::table('art_follows')->where('creator_id', $user->id)->count()],
        ]);
    }

    /** GET /art/me : mon espace créatif. */
    public function me(Request $request)
    {
        $user = $request->user();
        return response()->json(['success' => true, 'data' => $this->art->creator($user) + [
            'pseudonym' => $this->art->profile($user->id)?->pseudonym,
        ] + $this->art->creatorStats($user) + $this->myStats($user)]);
    }

    /** POST /art/me (multipart) : pseudonyme, présentation et avatar. */
    public function updateMe(Request $request)
    {
        $data = $request->validate([
            'pseudonym' => 'nullable|string|max:60',
            'bio' => 'nullable|string|max:500',
            'avatar' => 'nullable|image|max:5120',
            'remove_avatar' => 'nullable|boolean',
        ]);
        $user = $request->user();
        $profile = ArtProfile::firstOrNew(['user_id' => $user->id]);
        $profile->pseudonym = isset($data['pseudonym']) ? (trim($data['pseudonym']) ?: null) : $profile->pseudonym;
        $profile->bio = array_key_exists('bio', $data) ? (trim((string) $data['bio']) ?: null) : $profile->bio;
        if ($request->hasFile('avatar') || $request->boolean('remove_avatar')) {
            $this->deleteFiles([$profile->avatar]);
            $profile->avatar = $request->hasFile('avatar') ? $request->file('avatar')->store('art/avatars', 'public') : null;
        }
        $profile->save();

        return $this->me($request);
    }

    // ----- Défis créatifs -----

    /** GET /art/challenges : défis ouverts, à venir et passés (expositions). */
    public function challenges(Request $request)
    {
        $user = $request->user();
        $all = ArtChallenge::where('is_published', true)->withCount(['works' => fn ($q) => $q->published()])
            ->orderBy('starts_at')->orderBy('id')->get()->groupBy('status');

        $present = fn ($list) => collect($list)->map(fn ($c) => $this->art->presentChallenge($c, $user))->values();

        return response()->json([
            'success' => true,
            'data' => [
                'open' => $present($all->get('open', [])),
                'upcoming' => $present($all->get('upcoming', [])),
                'past' => $present(collect($all->get('ended', []))->sortByDesc('ends_at')->take(30)),
            ],
        ]);
    }

    /** GET /art/challenges/{challenge} : le défi et l'exposition des œuvres reçues. */
    public function challenge(Request $request, ArtChallenge $challenge)
    {
        abort_unless($challenge->is_published, 404);
        $works = ArtWork::published()->where('art_challenge_id', $challenge->id)->latest('published_at')->limit(100)->get();

        return response()->json([
            'success' => true,
            'data' => $this->art->presentChallenge($challenge->loadCount(['works' => fn ($q) => $q->published()]), $request->user()) + [
                'works' => $this->art->presentWorks($works, $request->user()),
            ],
        ]);
    }

    // ----- Outils -----

    private function presentCategory(ArtCategory $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'description' => $c->description,
            'image_url' => $c->image_url, 'works_count' => (int) ($c->works_count ?? 0),
        ];
    }

    private function activities(): array
    {
        return ArtActivity::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (ArtActivity $a) => [
                'id' => $a->id, 'title' => $a->title, 'emoji' => $a->emoji, 'mission' => $a->mission, 'category_id' => $a->art_category_id,
            ])->values()->all();
    }

    private function inspirations(): array
    {
        return ArtInspiration::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (ArtInspiration $i) => [
                'id' => $i->id, 'title' => $i->title, 'body' => $i->body, 'author' => $i->author, 'image_url' => $i->image_url, 'link' => $i->link,
            ])->values()->all();
    }

    private function myStats(User $user): array
    {
        $mine = ArtWork::where('user_id', $user->id);
        return [
            'published_count' => (clone $mine)->where('status', 'published')->count(),
            'pending_count' => (clone $mine)->where('status', 'pending')->count(),
            'drafts_count' => (clone $mine)->where('status', 'draft')->count(),
            'favorites_count' => DB::table('art_favorites')->where('user_id', $user->id)->count(),
            'has_profile' => ArtProfile::where('user_id', $user->id)->exists(),
        ];
    }

    private function ensureVisible(ArtWork $work, User $user): void
    {
        $allowed = $work->isPublished() || $work->user_id === $user->id
            || ($work->status !== 'hidden' && $work->collaborators()->where('users.id', $user->id)->exists());
        abort_unless($allowed, 404);
    }

    private function ensurePublished(ArtWork $work): void
    {
        abort_unless($work->isPublished(), 404, 'Cette création n\'est pas publiée.');
    }

    private function validateWork(Request $request, ?ArtWork $work): array
    {
        $type = $request->input('media_type', $work?->media_type);
        $fileRule = match ($type) {
            'video' => 'file|mimes:mp4,mov,qt,webm,3gp,m4v|max:51200',
            'audio' => 'file|mimes:mp3,mpga,m4a,mp4,aac,wav,ogg,oga,webm,3gp|max:20480',
            default => 'image|max:10240',
        };

        $data = $request->validate([
            'title' => ($work ? 'sometimes|' : '') . 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'media_type' => ($work ? 'sometimes|' : '') . 'required|in:' . implode(',', array_keys(ArtWork::MEDIA_TYPES)),
            'text_content' => 'nullable|string|max:20000',
            'category_id' => ['nullable', 'integer', Rule::exists('art_categories', 'id')->where('is_active', true)],
            'challenge_id' => ['nullable', 'integer', Rule::exists('art_challenges', 'id')->where('is_published', true)],
            'activity_id' => ['nullable', 'integer', Rule::exists('art_activities', 'id')],
            'collaborators' => 'nullable|array|max:5',
            'collaborators.*' => 'integer|exists:users,id',
            'publish' => 'nullable|boolean',
            'media' => 'nullable|array|max:' . ($type === 'photo' || $type === 'drawing' ? 6 : 1),
            'media.*' => $fileRule,
            'keep_media' => 'nullable|array',
            'keep_media.*' => 'nullable|string',
        ], [
            'media.*.max' => 'Le fichier est trop lourd.',
            'media.*.mimes' => 'Ce format de fichier n\'est pas accepté.',
            'media.*.image' => 'Le fichier doit être une image.',
        ]);

        if (!empty($data['challenge_id']) && $request->boolean('publish')) {
            $challenge = ArtChallenge::find($data['challenge_id']);
            if ($challenge && $challenge->status !== 'open' && (int) $work?->art_challenge_id !== (int) $challenge->id) {
                throw ValidationException::withMessages(['challenge_id' => $challenge->status === 'upcoming'
                    ? 'Ce défi n\'est pas encore ouvert.' : 'Ce défi est terminé.']);
            }
        }
        return $data;
    }

    /** Remplit l'œuvre ; les fichiers envoyés s'ajoutent à ceux que l'auteur garde (keep_media). */
    private function fill(ArtWork $work, Request $request, array $data): void
    {
        foreach (['title', 'description', 'media_type', 'text_content'] as $field) {
            if (array_key_exists($field, $data)) {
                $work->{$field} = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        foreach (['category_id' => 'art_category_id', 'challenge_id' => 'art_challenge_id', 'activity_id' => 'art_activity_id'] as $input => $column) {
            if ($request->has($input)) {
                $work->{$column} = $data[$input] ?? null;
            }
        }

        $current = (array) $work->media;
        if ($request->hasFile('media') || $request->has('keep_media')) {
            $keep = $request->has('keep_media')
                ? array_values(array_filter($current, fn ($p) => in_array($p, $data['keep_media'] ?? [], true)
                    || in_array(ArtWork::publicMediaUrl($p), $data['keep_media'] ?? [], true)))
                : ($request->hasFile('media') ? [] : $current);
            $this->deleteFiles(array_diff($current, $keep));
            $stored = [];
            foreach ((array) $request->file('media', []) as $file) {
                $stored[] = $file->store('art/works/' . $work->user_id, 'public');
            }
            $work->media = array_values(array_merge($keep, $stored));
        }

        $type = $work->media_type;
        if ($request->boolean('publish')) {
            $hasContent = $type === 'text' ? trim((string) $work->text_content) !== '' : count((array) $work->media) > 0;
            if (!$hasContent) {
                throw ValidationException::withMessages([$type === 'text' ? 'text_content' : 'media' => $type === 'text'
                    ? 'Écris ton texte avant de le publier.' : 'Ajoute ta création (fichier) avant de la publier.']);
            }
            if ($work->status !== 'published') {
                $work->status = $this->art->requiresApproval() ? 'pending' : 'published';
            }
            if ($work->status === 'published' && !$work->published_at) {
                $work->published_at = now();
            }
        } elseif ($request->has('publish') && in_array($work->status, ['published', 'pending'], true)) {
            // « publish = 0 » : l'auteur retire sa création de la galerie.
            $work->status = 'draft';
        }
    }

    private function syncCollaborators(ArtWork $work, array $ids, User $author): void
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $author->id)->unique()->values()->all();
        $work->collaborators()->sync($ids);
    }

    private function deleteFiles(iterable $paths): void
    {
        foreach ($paths as $path) {
            if ($path && !str_starts_with($path, 'http') && !str_contains($path, '-defaults/')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    private function statusMessage(ArtWork $work): string
    {
        return match ($work->status) {
            'published' => 'Ta création est exposée dans la galerie.',
            'pending' => 'Ta création a été envoyée. Elle apparaîtra dans la galerie après validation par l\'équipe.',
            default => 'Création enregistrée dans ton espace créatif.',
        };
    }
}
