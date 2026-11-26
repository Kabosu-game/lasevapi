@extends('admin.layout')

@section('title', 'LASÈV ART — Œuvres')

@php
    $statusColors = ['draft' => 'secondary', 'pending' => 'warning', 'published' => 'success', 'hidden' => 'dark'];
    $filters = ['' => 'Toutes (hors brouillons)', 'pending' => 'En attente (' . $counts['pending'] . ')', 'reported' => 'Signalées (' . $counts['reported'] . ')', 'published' => 'Publiées', 'featured' => 'Coups de cœur', 'hidden' => 'Masquées'];
@endphp

@section('content')
<div class="content-header">
    <h1><i class="bi bi-palette"></i> LASÈV ART — Œuvres et modération</h1>
</div>

@include('admin.catalog._tabs')

<div class="alert alert-info">
    <i class="bi bi-shield-check"></i>
    @if($requiresApproval)
        Les œuvres soumises attendent votre validation avant d'apparaître dans la galerie.
    @else
        Les œuvres sont publiées directement. Les membres peuvent signaler une œuvre ou un commentaire ; les signalements apparaissent en premier.
    @endif
    <a href="{{ route('admin.catalog.settings', 'art') }}">Modifier ce réglage</a>
    @if($counts['reported_comments'])
        <br><i class="bi bi-flag text-danger"></i> {{ $counts['reported_comments'] }} commentaire(s) signalé(s) : ouvrez l'œuvre concernée pour les traiter.
    @endif
</div>

<form method="GET" class="card mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div>
            <label class="form-label small mb-1" for="status">Afficher</label>
            <select id="status" name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach($filters as $value => $label)
                    <option value="{{ $value }}" @selected(request('status', '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label small mb-1" for="q">Rechercher</label>
            <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Titre ou membre">
        </div>
        @foreach(['category', 'challenge'] as $param)
            @if(request($param))<input type="hidden" name="{{ $param }}" value="{{ request($param) }}">@endif
        @endforeach
        <button class="btn btn-sm btn-primary">Filtrer</button>
        @if(request()->hasAny(['status', 'q', 'category', 'challenge']))
            <a href="{{ route('admin.art-works.index') }}" class="btn btn-sm btn-outline-secondary">Effacer</a>
        @endif
    </div>
</form>

<div class="row g-3">
@forelse($works as $work)
    @php($cover = $work->mediaUrls()[0] ?? null)
    <div class="col-sm-6 col-lg-4 col-xl-3">
        <div class="card h-100">
            <a href="{{ route('admin.art-works.show', $work) }}" class="text-decoration-none text-dark">
                @if($cover && in_array($work->media_type, ['photo', 'drawing']))
                    <img src="{{ $cover }}" alt="" class="card-img-top" style="height:170px;object-fit:cover;">
                @else
                    <div class="d-flex align-items-center justify-content-center bg-light" style="height:170px;border-radius:10px 10px 0 0;">
                        <i class="bi {{ ['video' => 'bi-camera-video', 'audio' => 'bi-music-note-beamed', 'text' => 'bi-file-text'][$work->media_type] ?? 'bi-image' }}" style="font-size:42px;color:var(--primary-color);"></i>
                    </div>
                @endif
                <div class="card-body pb-2">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <strong>{{ $work->title }}</strong>
                        @if($work->is_featured)<i class="bi bi-heart-fill text-danger" title="Coup de cœur"></i>@endif
                    </div>
                    <small class="text-muted d-block">{{ $art->authorName($work->user) }} · {{ \App\Models\ArtWork::MEDIA_TYPES[$work->media_type] ?? $work->media_type }}</small>
                    @if($work->challenge)<small class="text-muted d-block">{{ $work->challenge->label() }}</small>@endif
                    <span class="badge bg-{{ $statusColors[$work->status] ?? 'secondary' }} mt-1">{{ \App\Models\ArtWork::STATUSES[$work->status] ?? $work->status }}</span>
                    @if($work->open_reports_count)<span class="badge bg-danger mt-1"><i class="bi bi-flag"></i> {{ $work->open_reports_count }}</span>@endif
                </div>
            </a>
            <div class="card-footer bg-white border-0 pt-0 d-flex gap-1">
                @if($work->status !== 'published')
                    <form method="POST" action="{{ route('admin.art-works.status', $work) }}">@csrf<input type="hidden" name="status" value="published"><button class="btn btn-sm btn-success" title="Publier"><i class="bi bi-check-lg"></i></button></form>
                @endif
                @if($work->status !== 'hidden')
                    <form method="POST" action="{{ route('admin.art-works.status', $work) }}">@csrf<input type="hidden" name="status" value="hidden"><button class="btn btn-sm btn-outline-dark" title="Masquer"><i class="bi bi-eye-slash"></i></button></form>
                @endif
                <form method="POST" action="{{ route('admin.art-works.feature', $work) }}">@csrf<button class="btn btn-sm btn-outline-danger" title="{{ $work->is_featured ? 'Retirer des coups de cœur' : 'Coup de cœur' }}"><i class="bi {{ $work->is_featured ? 'bi-heart-fill' : 'bi-heart' }}"></i></button></form>
                <a href="{{ route('admin.art-works.show', $work) }}" class="btn btn-sm btn-outline-primary ms-auto">Ouvrir</a>
            </div>
        </div>
    </div>
@empty
    <div class="col-12"><div class="card"><div class="card-body text-center text-muted py-5">Aucune œuvre pour ce filtre.</div></div></div>
@endforelse
</div>
<div class="d-flex justify-content-center mt-3">{{ $works->links() }}</div>
@endsection
