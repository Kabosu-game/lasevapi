<ul class="nav nav-pills flex-wrap gap-1 mb-3">
    @foreach($tabs as [$label, $url, $icon, $active])
        <li class="nav-item">
            <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ $url }}" style="{{ $active ? 'background-color: var(--primary-color);' : 'color: var(--primary-color);' }}">
                <i class="bi {{ $icon }}"></i> {{ $label }}
            </a>
        </li>
    @endforeach
</ul>
