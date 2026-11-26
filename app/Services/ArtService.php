<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\ArtChallenge;
use App\Models\ArtComment;
use App\Models\ArtProfile;
use App\Models\ArtWork;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * LASÈV ART : présentation des œuvres et des créateurs, appréciations, favoris et abonnements.
 * La galerie met en avant la diversité et la participation, pas la popularité : aucun classement
 * n'est fait sur le nombre d'appréciations.
 */
class ArtService
{
    /** @var array<int,ArtProfile|null> */
    private array $profiles = [];

    public function requiresApproval(): bool
    {
        return filter_var(AppSetting::getValue('art_requires_approval', '0'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Nom affiché : pseudonyme du profil créatif, sinon prénom + initiale. */
    public function authorName(?User $user): string
    {
        if (!$user) {
            return 'Membre LASÈV';
        }
        $profile = $this->profile($user->id);
        if ($profile && trim((string) $profile->pseudonym) !== '') {
            return trim($profile->pseudonym);
        }
        $name = trim((string) $user->name);
        if ($name === '' || $name === 'Membre LASÈV') {
            return 'Membre LASÈV';
        }
        $parts = preg_split('/\s+/', $name);
        return $parts[0] . (isset($parts[1]) ? ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.' : '');
    }

    public function profile(int $userId): ?ArtProfile
    {
        if (!array_key_exists($userId, $this->profiles)) {
            $this->profiles[$userId] = ArtProfile::where('user_id', $userId)->first();
        }
        return $this->profiles[$userId];
    }

    /** Charge en une requête les profils des auteurs d'une liste d'œuvres. */
    public function preloadProfiles(iterable $userIds): void
    {
        $ids = collect($userIds)->filter()->unique()->reject(fn ($id) => array_key_exists($id, $this->profiles));
        if ($ids->isEmpty()) {
            return;
        }
        $found = ArtProfile::whereIn('user_id', $ids)->get()->keyBy('user_id');
        foreach ($ids as $id) {
            $this->profiles[$id] = $found->get($id);
        }
    }

    public function creator(?User $user): array
    {
        $profile = $user ? $this->profile($user->id) : null;
        return [
            'id' => $user?->id,
            'name' => $this->authorName($user),
            'avatar_url' => $profile?->avatar_url,
            'bio' => $profile?->bio,
        ];
    }

    /**
     * Identifiants des œuvres appréciées / mises en favori par le visiteur, parmi une liste.
     *
     * @return array{liked: list<int>, favorited: list<int>}
     */
    public function viewerState(User $viewer, Collection $works): array
    {
        $ids = $works->pluck('id');
        return [
            'liked' => DB::table('art_likes')->where('user_id', $viewer->id)->whereIn('art_work_id', $ids)->pluck('art_work_id')->map(fn ($v) => (int) $v)->all(),
            'favorited' => DB::table('art_favorites')->where('user_id', $viewer->id)->whereIn('art_work_id', $ids)->pluck('art_work_id')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    /** @return list<array> */
    public function presentWorks(Collection $works, User $viewer): array
    {
        $works = new \Illuminate\Database\Eloquent\Collection($works->all());
        $works->loadMissing(['user:id,name', 'collaborators:id,name', 'category:id,name', 'challenge:id,number,title', 'activity:id,title,emoji']);
        $this->preloadProfiles($works->pluck('user_id')->merge($works->flatMap(fn ($w) => $w->collaborators->pluck('id'))));
        $state = $this->viewerState($viewer, $works);
        return $works->map(fn (ArtWork $w) => $this->presentWork($w, $viewer, $state))->values()->all();
    }

    public function presentWork(ArtWork $w, User $viewer, ?array $state = null): array
    {
        $state ??= $this->viewerState($viewer, collect([$w]));
        $isMine = $w->user_id === $viewer->id;
        $isCollaborator = $w->collaborators->contains('id', $viewer->id);

        return [
            'id' => $w->id,
            'title' => $w->title,
            'description' => $w->description,
            'media_type' => $w->media_type,
            'media_type_label' => ArtWork::MEDIA_TYPES[$w->media_type] ?? $w->media_type,
            'media_urls' => $w->mediaUrls(),
            'text_content' => $w->text_content,
            'category' => $w->category ? ['id' => $w->category->id, 'name' => $w->category->name] : null,
            'challenge' => $w->challenge ? ['id' => $w->challenge->id, 'label' => $w->challenge->label(), 'title' => $w->challenge->title] : null,
            'activity' => $w->activity ? ['id' => $w->activity->id, 'title' => $w->activity->title, 'emoji' => $w->activity->emoji] : null,
            'author' => $this->creator($w->user),
            'collaborators' => $w->collaborators->map(fn (User $u) => $this->creator($u))->values()->all(),
            'status' => $w->status,
            'status_label' => ArtWork::STATUSES[$w->status] ?? $w->status,
            'is_featured' => $w->is_featured,
            'published_at' => $w->published_at?->toIso8601String(),
            'created_at' => $w->created_at?->toIso8601String(),
            'likes_count' => $w->likes_count,
            'comments_count' => $w->comments_count,
            'liked' => in_array($w->id, $state['liked'], true),
            'favorited' => in_array($w->id, $state['favorited'], true),
            'is_mine' => $isMine,
            'is_collaborator' => $isCollaborator,
            'share_url' => $w->isPublished() ? $w->shareUrl() : null,
        ];
    }

    public function presentComment(ArtComment $c, User $viewer, ArtWork $work): array
    {
        return [
            'id' => $c->id,
            'body' => $c->body,
            'author' => $this->creator($c->user),
            'created_at' => $c->created_at?->toIso8601String(),
            'can_delete' => $c->user_id === $viewer->id || $work->user_id === $viewer->id,
        ];
    }

    public function presentChallenge(ArtChallenge $c, ?User $viewer = null): array
    {
        $worksCount = $c->works_count ?? $c->works()->published()->count();
        return [
            'id' => $c->id,
            'number' => $c->number,
            'label' => $c->label(),
            'title' => $c->title,
            'theme' => $c->theme,
            'subtitle' => $c->subtitle,
            'description' => $c->description,
            'image_url' => $c->image_url,
            'starts_at' => $c->starts_at?->toDateString(),
            'ends_at' => $c->ends_at?->toDateString(),
            'days_left' => $c->status === 'open' ? now()->startOfDay()->diffInDays($c->ends_at) + 1 : null,
            'duration_days' => $c->starts_at && $c->ends_at ? $c->starts_at->diffInDays($c->ends_at) + 1 : null,
            'status' => $c->status,
            'is_collaborative' => $c->is_collaborative,
            'works_count' => (int) $worksCount,
            'my_works_count' => $viewer ? ArtWork::where('art_challenge_id', $c->id)->where('user_id', $viewer->id)->whereIn('status', ['published', 'pending'])->count() : 0,
        ];
    }

    /** Recalcule le compteur d'appréciations (évite toute dérive en cas d'accès concurrents). */
    public function refreshCounts(ArtWork $work): void
    {
        $work->forceFill([
            'likes_count' => DB::table('art_likes')->where('art_work_id', $work->id)->count(),
            'comments_count' => $work->comments()->where('is_hidden', false)->count(),
        ])->save();
    }

    /** Ajoute ou retire une ligne (appréciation, favori, abonnement) et renvoie le nouvel état. */
    public function toggle(string $table, array $keys): bool
    {
        $query = DB::table($table)->where($keys);
        if ($query->exists()) {
            $query->delete();
            return false;
        }
        DB::table($table)->insertOrIgnore($keys + ['created_at' => now(), 'updated_at' => now()]);
        return true;
    }

    /** Créateurs : membres ayant un profil créatif ou au moins une œuvre publiée. */
    public function creatorsQuery()
    {
        return User::query()->where(function ($q) {
            $q->whereExists(fn ($s) => $s->from('art_profiles')->whereColumn('art_profiles.user_id', 'users.id'))
                ->orWhereExists(fn ($s) => $s->from('art_works')->whereColumn('art_works.user_id', 'users.id')->where('status', 'published'));
        })->where(fn ($q) => $q->whereNull('role')->orWhere('role', '!=', 'admin'));
    }

    public function creatorStats(User $user): array
    {
        $works = ArtWork::published()->where('user_id', $user->id);
        $first = (clone $works)->min('published_at');
        return [
            'works_count' => (clone $works)->count(),
            'challenges_count' => (clone $works)->whereNotNull('art_challenge_id')->distinct()->count('art_challenge_id'),
            'collaborations_count' => DB::table('art_work_collaborators')->join('art_works', 'art_works.id', '=', 'art_work_collaborators.art_work_id')
                ->where('art_work_collaborators.user_id', $user->id)->where('art_works.status', 'published')->count(),
            'followers_count' => DB::table('art_follows')->where('creator_id', $user->id)->count(),
            'following_count' => DB::table('art_follows')->where('follower_id', $user->id)->count(),
            'since' => $first ? \Illuminate\Support\Carbon::parse($first)->toDateString() : null,
            'is_new_talent' => $first !== null && \Illuminate\Support\Carbon::parse($first)->gt(now()->subDays(30)),
        ];
    }
}
