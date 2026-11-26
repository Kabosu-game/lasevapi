<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArtComment;
use App\Models\ArtReport;
use App\Models\ArtWork;
use App\Services\ArtService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** LASÈV ART : modération des œuvres, des commentaires et des signalements ; coups de cœur. */
class ArtWorkAdminController extends Controller
{
    public function __construct(private ArtService $art)
    {
    }

    public function index(Request $request)
    {
        $query = ArtWork::with(['user:id,name', 'category:id,name', 'challenge:id,number,title'])
            ->withCount(['reports as open_reports_count' => fn ($q) => $q->whereNull('resolved_at')]);

        $status = $request->query('status');
        if ($status === 'reported') {
            $query->whereHas('reports', fn ($q) => $q->whereNull('resolved_at'));
        } elseif ($status === 'featured') {
            $query->where('is_featured', true);
        } elseif ($status && array_key_exists($status, ArtWork::STATUSES)) {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', 'draft'); // les brouillons restent privés
        }
        foreach (['category' => 'art_category_id', 'challenge' => 'art_challenge_id'] as $param => $column) {
            if ($request->filled($param)) {
                $query->where($column, $request->integer($param));
            }
        }
        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")));
        }

        $works = $query->orderByDesc('open_reports_count')->latest('updated_at')->paginate(24)->withQueryString();

        return view('admin.art.works.index', [
            'works' => $works,
            'art' => $this->art,
            'counts' => [
                'pending' => ArtWork::where('status', 'pending')->count(),
                'reported' => ArtWork::whereHas('reports', fn ($q) => $q->whereNull('resolved_at'))->count(),
                'reported_comments' => ArtReport::whereNull('resolved_at')->whereNotNull('art_comment_id')->count(),
            ],
            'requiresApproval' => $this->art->requiresApproval(),
            'tabs' => $this->tabs(),
        ]);
    }

    public function show(ArtWork $artWork)
    {
        $artWork->load(['user:id,name', 'collaborators:id,name', 'category', 'challenge', 'activity']);
        return view('admin.art.works.show', [
            'work' => $artWork,
            'art' => $this->art,
            'comments' => $artWork->comments()->with('user:id,name')->withCount(['reports' => fn ($q) => $q->whereNull('resolved_at')])->latest()->get(),
            'reports' => $artWork->reports()->with(['user:id,name', 'comment'])->latest()->get(),
            'tabs' => $this->tabs(),
        ]);
    }

    /** Publier (valider), masquer ou remettre en brouillon. */
    public function status(Request $request, ArtWork $artWork)
    {
        $data = $request->validate(['status' => 'required|in:published,hidden']);
        $artWork->status = $data['status'];
        if ($data['status'] === 'published' && !$artWork->published_at) {
            $artWork->published_at = now();
        }
        $artWork->save();
        if ($data['status'] === 'hidden') {
            $artWork->reports()->whereNull('resolved_at')->update(['resolved_at' => now()]);
        }
        return back()->with('success', $data['status'] === 'published' ? 'Œuvre publiée dans la galerie.' : 'Œuvre masquée : elle n\'est plus visible dans la galerie.');
    }

    public function feature(ArtWork $artWork)
    {
        $artWork->update(['is_featured' => !$artWork->is_featured]);
        return back()->with('success', $artWork->is_featured ? 'Ajoutée aux coups de cœur (espace Inspiration).' : 'Retirée des coups de cœur.');
    }

    public function destroy(ArtWork $artWork)
    {
        foreach ((array) $artWork->media as $path) {
            if ($path && !str_starts_with($path, 'http')) {
                Storage::disk('public')->delete($path);
            }
        }
        $artWork->delete();
        return redirect()->route('admin.art-works.index')->with('success', 'Œuvre supprimée.');
    }

    public function toggleComment(ArtComment $comment)
    {
        $comment->update(['is_hidden' => !$comment->is_hidden]);
        if ($comment->is_hidden) {
            ArtReport::where('art_comment_id', $comment->id)->whereNull('resolved_at')->update(['resolved_at' => now()]);
        }
        if ($comment->work) {
            $this->art->refreshCounts($comment->work);
        }
        return back()->with('success', $comment->is_hidden ? 'Commentaire masqué.' : 'Commentaire de nouveau visible.');
    }

    public function resolveReport(ArtReport $report)
    {
        $report->update(['resolved_at' => now()]);
        return back()->with('success', 'Signalement classé sans suite.');
    }

    private function tabs(): array
    {
        $tabs = [['Œuvres et modération', route('admin.art-works.index'), 'bi-images', true]];
        foreach (\App\Admin\CatalogResources::forGroup('art') as $name => $def) {
            $tabs[] = [$def['title'], route('admin.catalog.index', $name), $def['icon'], false];
        }
        $tabs[] = ['Réglages', route('admin.catalog.settings', 'art'), 'bi-sliders', false];
        return $tabs;
    }
}
