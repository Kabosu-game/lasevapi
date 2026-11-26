@extends('admin.layout')

@section('title', 'LASÈV ART — ' . $work->title)

@section('content')
<div class="content-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1><i class="bi bi-image"></i> {{ $work->title }}</h1>
    <div class="d-flex gap-2">
        @if($work->status !== 'published')
            <form method="POST" action="{{ route('admin.art-works.status', $work) }}">@csrf<input type="hidden" name="status" value="published"><button class="btn btn-success"><i class="bi bi-check-lg"></i> Publier</button></form>
        @endif
        @if($work->status !== 'hidden')
            <form method="POST" action="{{ route('admin.art-works.status', $work) }}">@csrf<input type="hidden" name="status" value="hidden"><button class="btn btn-dark"><i class="bi bi-eye-slash"></i> Masquer</button></form>
        @endif
        <form method="POST" action="{{ route('admin.art-works.feature', $work) }}">@csrf<button class="btn btn-outline-danger"><i class="bi {{ $work->is_featured ? 'bi-heart-fill' : 'bi-heart' }}"></i> {{ $work->is_featured ? 'Retirer des coups de cœur' : 'Coup de cœur' }}</button></form>
        <form method="POST" action="{{ route('admin.art-works.destroy', $work) }}" onsubmit="return confirm('Supprimer définitivement cette œuvre, ses fichiers et ses commentaires ?');">@csrf @method('DELETE')<button class="btn btn-danger"><i class="bi bi-trash"></i></button></form>
    </div>
</div>

@include('admin.catalog._tabs')

<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                @foreach($work->mediaUrls() as $url)
                    @if(in_array($work->media_type, ['photo', 'drawing']))
                        <img src="{{ $url }}" alt="" class="img-fluid rounded mb-2">
                    @elseif($work->media_type === 'video')
                        <video src="{{ $url }}" controls class="w-100 rounded mb-2"></video>
                    @elseif($work->media_type === 'audio')
                        <audio src="{{ $url }}" controls class="w-100 mb-2"></audio>
                    @endif
                @endforeach
                @if($work->text_content)
                    <div class="p-3 bg-light rounded" style="white-space: pre-wrap;">{{ $work->text_content }}</div>
                @endif
                @if($work->description)
                    <p class="mt-3 fst-italic">« {{ $work->description }} »</p>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Informations</div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt>Auteur</dt><dd>{{ $art->authorName($work->user) }} <small class="text-muted">({{ $work->user?->name }})</small></dd>
                    @if($work->collaborators->isNotEmpty())
                        <dt>Collaborateurs</dt><dd>{{ $work->collaborators->map(fn ($u) => $art->authorName($u))->implode(', ') }}</dd>
                    @endif
                    <dt>Statut</dt><dd>{{ \App\Models\ArtWork::STATUSES[$work->status] ?? $work->status }}</dd>
                    <dt>Type</dt><dd>{{ \App\Models\ArtWork::MEDIA_TYPES[$work->media_type] ?? $work->media_type }}</dd>
                    @if($work->category)<dt>Catégorie</dt><dd>{{ $work->category->name }}</dd>@endif
                    @if($work->challenge)<dt>Défi</dt><dd>{{ $work->challenge->label() }} — {{ $work->challenge->title }}</dd>@endif
                    @if($work->activity)<dt>Activité</dt><dd>{{ $work->activity->title }}</dd>@endif
                    <dt>Créée le</dt><dd>{{ $work->created_at?->format('d/m/Y H:i') }}</dd>
                    @if($work->published_at)<dt>Publiée le</dt><dd>{{ $work->published_at->format('d/m/Y H:i') }}</dd>@endif
                    <dt>Appréciations / commentaires</dt><dd>{{ $work->likes_count }} / {{ $work->comments_count }}</dd>
                    @if($work->isPublished())<dt>Page publique</dt><dd><a href="{{ $work->shareUrl() }}" target="_blank" rel="noopener">{{ $work->shareUrl() }}</a></dd>@endif
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Signalements</div>
            <div class="card-body">
                @forelse($reports as $report)
                    <div class="border-bottom pb-2 mb-2">
                        <small class="text-muted">{{ $report->created_at?->format('d/m/Y H:i') }} · {{ $report->user?->name }}
                            · {{ $report->art_comment_id ? 'commentaire' : 'œuvre' }}</small>
                        <div>{{ $report->reason ?: 'Sans motif précisé.' }}</div>
                        @if($report->comment)<div class="small text-muted">Commentaire : « {{ \Illuminate\Support\Str::limit($report->comment->body, 120) }} »</div>@endif
                        @if($report->resolved_at)
                            <span class="badge bg-secondary">Traité</span>
                        @else
                            <form method="POST" action="{{ route('admin.art-reports.resolve', $report) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">Classer sans suite</button></form>
                        @endif
                    </div>
                @empty
                    <p class="text-muted mb-0">Aucun signalement.</p>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header">Commentaires ({{ $comments->count() }})</div>
            <div class="card-body">
                @forelse($comments as $comment)
                    <div class="border-bottom pb-2 mb-2 {{ $comment->is_hidden ? 'opacity-50' : '' }}">
                        <small class="text-muted">{{ $art->authorName($comment->user) }} · {{ $comment->created_at?->format('d/m/Y H:i') }}</small>
                        @if($comment->reports_count)<span class="badge bg-danger"><i class="bi bi-flag"></i> {{ $comment->reports_count }}</span>@endif
                        <div>{{ $comment->body }}</div>
                        <form method="POST" action="{{ route('admin.art-comments.toggle', $comment) }}">@csrf
                            <button class="btn btn-sm btn-link p-0">{{ $comment->is_hidden ? 'Rendre visible' : 'Masquer' }}</button>
                        </form>
                    </div>
                @empty
                    <p class="text-muted mb-0">Aucun commentaire.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
