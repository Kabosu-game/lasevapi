@extends('admin.layout')

@section('title', $groupDef['title'] . ' — Réglages')

@section('content')
<div class="content-header">
    <h1><i class="bi {{ $groupDef['icon'] }}"></i> {{ $groupDef['title'] }} — Réglages</h1>
</div>

@include('admin.catalog._tabs')

<div class="card">
    <div class="card-body">
        <form action="{{ route('admin.catalog.settings.save', $group) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @foreach($settings as $setting)
                <div class="mb-4">
                    @if($setting->type === 'boolean')
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="{{ $setting->key }}" name="{{ $setting->key }}" value="1" @checked(filter_var($setting->value, FILTER_VALIDATE_BOOLEAN))>
                            <label class="form-check-label fw-semibold" for="{{ $setting->key }}">{{ $setting->label }}</label>
                        </div>
                    @else
                        <label class="form-label fw-semibold" for="{{ $setting->key }}">{{ $setting->label }}</label>
                        @if($setting->type === 'image')
                            @php($url = \App\Models\Loa::publicMediaUrl($setting->value))
                            @if($url)<div class="mb-2"><img src="{{ $url }}" alt="" style="max-height:120px;border-radius:8px;"></div>@endif
                            <input type="file" id="{{ $setting->key }}" name="{{ $setting->key }}" accept="image/*" class="form-control @error($setting->key) is-invalid @enderror">
                        @elseif($setting->type === 'textarea')
                            <textarea id="{{ $setting->key }}" name="{{ $setting->key }}" rows="3" class="form-control">{{ old($setting->key, $setting->value) }}</textarea>
                        @elseif($setting->type === 'number')
                            <input type="number" min="1" max="10" id="{{ $setting->key }}" name="{{ $setting->key }}" class="form-control @error($setting->key) is-invalid @enderror" value="{{ old($setting->key, $setting->value) }}" style="max-width:160px;">
                        @else
                            <input type="text" id="{{ $setting->key }}" name="{{ $setting->key }}" class="form-control" value="{{ old($setting->key, $setting->value) }}">
                        @endif
                        @error($setting->key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @endif
                    @if($setting->description)<small class="text-muted">{{ $setting->description }}</small>@endif
                </div>
            @endforeach
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle"></i> Enregistrer</button>
        </form>
    </div>
</div>
@endsection
