@props([
    'type',
    'id',
    'href',
    'label',
    'meta' => '',
    'icon' => '◇',
    'starred' => false,
    'active' => false,
])

<div class="if-context-nav__item console-nav-entity{{ $active ? ' is-active' : '' }}">
    <a href="{{ $href }}" class="console-nav-entity__link" @if($active) aria-current="page" @endif>
        <span class="console-nav-entity__icon" aria-hidden="true">{{ $icon }}</span>
        <span class="console-nav-entity__body">
            <span class="console-nav-entity__label">{{ $label }}</span>
            @if ($meta !== '')
                <small class="console-nav-entity__meta">{{ $meta }}</small>
            @endif
        </span>
    </a>
    <form method="POST" action="{{ route('console.navigation.star', ['type' => $type, 'id' => $id]) }}" class="console-nav-entity__star-form">
        @csrf
        <button type="submit"
            class="if-context-nav__pin console-nav-entity__star{{ $starred ? ' is-starred' : '' }}"
            aria-pressed="{{ $starred ? 'true' : 'false' }}"
            aria-label="{{ ($starred ? 'Unstar ' : 'Star ').$label }}"
            title="{{ $starred ? 'Unstar' : 'Star' }}">{{ $starred ? '★' : '☆' }}</button>
    </form>
</div>
