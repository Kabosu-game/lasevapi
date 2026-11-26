@extends('admin.layout')

@section('title', $def['title'])

@php
    $group = \App\Admin\CatalogResources::GROUPS[$def['group']];
    $filters = collect($def['filters'] ?? [])->map(fn ($f) => [$f[0], ($f[1])()]);
    $back = array_intersect_key(request()->query(), $def['filters'] ?? []);
@endphp

@section('content')
<div class="content-header d-flex justify-content-between align-items-center">
    <h1><i class="bi {{ $group['icon'] }}"></i> {{ $group['title'] }} — {{ $def['title'] }}</h1>
    <a href="{{ route('admin.catalog.create', ['resource' => $resource] + $back) }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Ajouter {{ $def['singular'] }}</a>
</div>

@include('admin.catalog._tabs')

@if(!empty($def['help']))
    <div class="alert alert-info"><i class="bi bi-info-circle"></i> {{ $def['help'] }}</div>
@endif

@if($filters->isNotEmpty())
    <form method="GET" class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-2 align-items-end">
            @foreach($filters as $column => [$label, $options])
                <div>
                    <label class="form-label small mb-1" for="filter-{{ $column }}">{{ $label }}</label>
                    <select id="filter-{{ $column }}" name="{{ $column }}" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Tous</option>
                        @foreach($options as $value => $text)
                            <option value="{{ $value }}" @selected((string) request($column) === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            @if($back)
                <a href="{{ route('admin.catalog.index', $resource) }}" class="btn btn-sm btn-outline-secondary">Effacer les filtres</a>
            @endif
        </div>
    </form>
@endif

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        @foreach($def['columns'] as [$label])<th>{{ $label }}</th>@endforeach
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($items as $item)
                    <tr>
                        @foreach($def['columns'] as [, $cell])
                            @php([$kind, $value] = array_pad($cell($item), 3, null))
                            <td>
                                @switch($kind)
                                    @case('image')
                                        @if($value)<img src="{{ $value }}" alt="" style="width:56px;height:56px;object-fit:cover;border-radius:8px;">@endif
                                        @break
                                    @case('bool')
                                        <span class="badge bg-{{ $value ? 'success' : 'secondary' }}">{{ $value ? 'Oui' : 'Non' }}</span>
                                        @break
                                    @case('badge')
                                        <span class="badge bg-light text-dark border">{{ $value }}</span>
                                        @break
                                    @case('link')
                                        <a href="{{ $cell($item)[2] }}">{{ $value }}</a>
                                        @break
                                    @case('html')
                                        {!! $value !!}
                                        @break
                                    @default
                                        {{ $value }}
                                @endswitch
                            </td>
                        @endforeach
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('admin.catalog.edit', ['resource' => $resource, 'id' => $item->getKey()] + $back) }}" class="btn btn-warning" title="Modifier"><i class="bi bi-pencil"></i></a>
                                <form action="{{ route('admin.catalog.destroy', ['resource' => $resource, 'id' => $item->getKey()]) }}" method="POST" class="d-inline" onsubmit="return confirm('Supprimer définitivement cet élément ?');">
                                    @csrf @method('DELETE')
                                    @foreach($back as $k => $v)<input type="hidden" name="_back[{{ $k }}]" value="{{ $v }}">@endforeach
                                    <button type="submit" class="btn btn-danger" title="Supprimer"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($def['columns']) + 1 }}" class="text-center text-muted py-5">Aucun élément pour le moment.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-flex justify-content-center mt-3">{{ $items->links() }}</div>
    </div>
</div>
@endsection
