@extends('admin.layout')

@section('title', $def['title'])

@php
    $group = \App\Admin\CatalogResources::GROUPS[$def['group']];
    $back = array_intersect_key(request()->query(), $def['filters'] ?? []);
    $action = $item->exists
        ? route('admin.catalog.update', ['resource' => $resource, 'id' => $item->getKey()])
        : route('admin.catalog.store', $resource);
@endphp

@section('content')
<div class="content-header">
    <h1><i class="bi {{ $def['icon'] }}"></i> {{ $item->exists ? 'Modifier' : 'Ajouter' }} {{ $def['singular'] }}</h1>
</div>

@include('admin.catalog._tabs')

<div class="card">
    <div class="card-body">
        <form action="{{ $action }}" method="POST" enctype="multipart/form-data">
            @csrf
            @if($item->exists) @method('PUT') @endif
            @foreach($back as $k => $v)<input type="hidden" name="_back[{{ $k }}]" value="{{ $v }}">@endforeach

            <div class="row">
            @foreach($def['fields'] as [$name, $label, $type, $rule, $options])
                @php
                    $required = str_contains($rule, 'required');
                    $value = old($name, $item->{$name});
                    $col = $options['col'] ?? 12;
                    $choices = isset($options['options']) ? ($options['options'])() : [];
                @endphp
                <div class="col-md-{{ $col }} mb-3">
                    @if($type === 'checkbox')
                        <div class="form-check form-switch mt-md-2">
                            <input class="form-check-input" type="checkbox" id="{{ $name }}" name="{{ $name }}" value="1" @checked($value)>
                            <label class="form-check-label" for="{{ $name }}">{{ $label }}</label>
                        </div>
                    @else
                        <label class="form-label" for="{{ $name }}">{{ $label }} @if($required)<span class="text-danger">*</span>@endif</label>
                        @switch($type)
                            @case('textarea')
                                <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $options['rows'] ?? 3 }}" class="form-control @error($name) is-invalid @enderror" placeholder="{{ $options['placeholder'] ?? '' }}">{{ $value }}</textarea>
                                @break
                            @case('select')
                                <select id="{{ $name }}" name="{{ $name }}" class="form-select @error($name) is-invalid @enderror">
                                    @if(!$required)<option value="">{{ $options['empty'] ?? '—' }}</option>@endif
                                    @foreach($choices as $optValue => $optLabel)
                                        <option value="{{ $optValue }}" @selected((string) $value === (string) $optValue)>{{ $optLabel }}</option>
                                    @endforeach
                                </select>
                                @break
                            @case('multiselect')
                                @php($selected = array_map('strval', (array) $value))
                                <div class="d-flex flex-wrap gap-3 border rounded p-2">
                                    @foreach($choices as $optValue => $optLabel)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="{{ $name }}-{{ $optValue }}" name="{{ $name }}[]" value="{{ $optValue }}" @checked(in_array((string) $optValue, $selected, true))>
                                            <label class="form-check-label" for="{{ $name }}-{{ $optValue }}">{{ $optLabel }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                @break
                            @case('image')
                            @case('file')
                                @php($url = \App\Models\Loa::publicMediaUrl($item->{$name}))
                                @if($url)
                                    <div class="mb-2 d-flex align-items-center gap-2">
                                        @if($type === 'image')
                                            <img src="{{ $url }}" alt="" style="max-height:90px;border-radius:8px;">
                                        @else
                                            <a href="{{ $url }}" target="_blank" rel="noopener"><i class="bi bi-film"></i> Fichier actuel</a>
                                        @endif
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="remove_{{ $name }}" name="remove_{{ $name }}" value="1">
                                            <label class="form-check-label small" for="remove_{{ $name }}">Retirer</label>
                                        </div>
                                    </div>
                                @endif
                                <input type="file" id="{{ $name }}" name="{{ $name }}" accept="{{ $options['accept'] ?? ($type === 'image' ? 'image/*' : '') }}" class="form-control @error($name) is-invalid @enderror">
                                @break
                            @case('color')
                                <input type="color" id="{{ $name }}" name="{{ $name }}" class="form-control form-control-color w-100 @error($name) is-invalid @enderror" value="{{ $value ?: '#D4A853' }}">
                                @break
                            @case('date')
                                <input type="date" id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" value="{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value }}">
                                @break
                            @default
                                <input type="{{ $type === 'number' ? 'number' : 'text' }}" id="{{ $name }}" name="{{ $name }}" class="form-control @error($name) is-invalid @enderror" value="{{ $value }}" placeholder="{{ $options['placeholder'] ?? '' }}">
                        @endswitch
                        @error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error($name . '.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @endif
                    @if(!empty($options['help']))<small class="text-muted">{{ $options['help'] }}</small>@endif
                </div>
            @endforeach
            </div>

            <div class="mt-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle"></i> Enregistrer</button>
                <a href="{{ route('admin.catalog.index', ['resource' => $resource] + $back) }}" class="btn btn-secondary">Annuler</a>
            </div>
        </form>
    </div>
</div>
@endsection
