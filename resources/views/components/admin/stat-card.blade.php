@props(['label', 'value', 'detail', 'tone' => 'teal', 'href' => null])

@if ($href)
    <a class="stat-card stat-card-link" href="{{ $href }}">
@else
    <article class="stat-card">
@endif
    <div class="stat-card-heading">
        <span class="stat-icon stat-icon-{{ $tone }}" aria-hidden="true">
            {{ $icon ?? '' }}
        </span>
        <h2>{{ $label }}</h2>
    </div>
    <p class="stat-value">{{ number_format($value, 0, ',', '.') }}</p>
    <p class="stat-detail stat-detail-{{ $tone }}">{{ $detail }}</p>
@if ($href)
    </a>
@else
    </article>
@endif
