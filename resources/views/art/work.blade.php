@php
    $author = $art->authorName($work->user);
    $media = $work->mediaUrls();
    $cover = in_array($work->media_type, ['photo', 'drawing']) ? ($media[0] ?? null) : null;
    $summary = \Illuminate\Support\Str::limit($work->description ?: ($work->text_content ?: 'Une création exposée dans LASÈV ART.'), 180);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $work->title }} — {{ $author }} · LASÈV ART</title>
    <meta name="description" content="{{ $summary }}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $work->title }} — {{ $author }}">
    <meta property="og:description" content="{{ $summary }}">
    <meta property="og:url" content="{{ $work->shareUrl() }}">
    @if($cover)<meta property="og:image" content="{{ $cover }}">@endif
    <style>
        :root { --green: #0F2A1A; --gold: #D4A853; --mint: #B9E4C9; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background: #0b1d12; color: #f3f3f3; line-height: 1.5; }
        header { padding: 18px 20px; border-bottom: 1px solid rgba(212,168,83,.3); display: flex; align-items: baseline; gap: 12px; }
        header strong { color: var(--gold); letter-spacing: .08em; }
        header span { color: var(--mint); font-size: 14px; }
        main { max-width: 760px; margin: 0 auto; padding: 24px 20px 48px; }
        .meta { color: #b8c4bc; font-size: 14px; margin: 4px 0 20px; }
        h1 { margin: 0; font-size: 28px; }
        .frame { background: #f4f1ea; padding: 14px; border-radius: 6px; box-shadow: 0 18px 40px rgba(0,0,0,.5); margin-bottom: 16px; }
        .frame img, .frame video { width: 100%; display: block; }
        audio { width: 100%; margin-bottom: 16px; }
        .text { background: rgba(255,255,255,.06); border-radius: 12px; padding: 20px; white-space: pre-wrap; font-size: 17px; }
        blockquote { margin: 20px 0; padding: 0 0 0 16px; border-left: 3px solid var(--gold); font-style: italic; color: #e5e5e5; }
        .cta { margin-top: 32px; padding: 20px; border-radius: 14px; background: rgba(212,168,83,.12); border: 1px solid rgba(212,168,83,.35); }
        .cta a { color: var(--gold); font-weight: 600; }
    </style>
</head>
<body>
<header><strong>LASÈV ART</strong><span>La galerie des talents</span></header>
<main>
    <h1>{{ $work->title }}</h1>
    <div class="meta">
        {{ $author }}@if($work->collaborators->isNotEmpty()) avec {{ $work->collaborators->map(fn ($u) => $art->authorName($u))->implode(', ') }}@endif
        @if($work->challenge) · {{ $work->challenge->label() }}@endif
        @if($work->category) · {{ $work->category->name }}@endif
        · {{ $work->published_at?->translatedFormat('j F Y') ?? $work->published_at?->format('d/m/Y') }}
    </div>

    @foreach($media as $url)
        @if(in_array($work->media_type, ['photo', 'drawing']))
            <div class="frame"><img src="{{ $url }}" alt="{{ $work->title }}"></div>
        @elseif($work->media_type === 'video')
            <div class="frame"><video src="{{ $url }}" controls playsinline></video></div>
        @elseif($work->media_type === 'audio')
            <audio src="{{ $url }}" controls></audio>
        @endif
    @endforeach

    @if($work->text_content)
        <div class="text">{{ $work->text_content }}</div>
    @endif

    @if($work->description)
        <blockquote>« {{ $work->description }} »</blockquote>
    @endif

    <div class="cta">
        Cette création a été exposée par un membre de LASÈV, l'application Mind · Body · Soul.
        <br><a href="{{ url('/') }}">Découvrir LASÈV et créer à ton tour</a>
    </div>
</main>
</body>
</html>
