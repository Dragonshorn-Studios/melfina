@props(['type', 'id', 'label'])

@php
    $navigationRow = app(\App\Support\ConsoleNavigation::class)
        ->rowsByKey(auth()->user())
        ->get($type.':'.$id);
    $isStarred = $navigationRow?->starred_at !== null;
@endphp

<form method="POST" action="{{ route('console.navigation.star', ['type' => $type, 'id' => $id]) }}" class="inline-flex">
    @csrf
    <button type="submit"
        class="{{ $isStarred ? 'text-amber' : 'text-steel' }} hover:text-amber"
        aria-pressed="{{ $isStarred ? 'true' : 'false' }}"
        aria-label="{{ ($isStarred ? 'Unstar ' : 'Star ').$label }}"
        title="{{ $isStarred ? 'Unstar' : 'Star' }}">{{ $isStarred ? '★' : '☆' }}</button>
</form>
