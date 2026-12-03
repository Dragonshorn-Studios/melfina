<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-if-theme="dark" data-if-brand="melfina">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- The console's fetch() calls send this token back on writes. --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' — ' : '' }}Melfina</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-void text-cream antialiased">
        @if (auth()->guest() || $bare)
            <div class="mx-auto flex min-h-screen w-full max-w-3xl flex-col px-6 py-12">
                <header class="mb-10 flex items-center gap-3 border-b border-border pb-6">
                    <svg class="h-8 w-8 shrink-0 text-amber" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                        <path d="M24 4 L28 16 L44 20 L28 24 L24 44 L20 24 L4 20 L20 16 Z" stroke="currentColor" stroke-width="2" fill="none"/>
                        <circle cx="24" cy="20" r="3" fill="currentColor"/>
                    </svg>
                    <p class="font-mono text-xs tracking-[0.2em] text-amber">MELFINA</p>
                    @auth
                        <form method="POST" action="{{ route('logout') }}" class="ml-auto">
                            @csrf
                            <button type="submit" class="font-mono text-xs text-steel underline decoration-border underline-offset-4 hover:text-amber">
                                logout
                            </button>
                        </form>
                    @endauth
                </header>
                {{ $slot }}
            </div>
        @else
            <div class="if-rail-layout console-shell">
                <nav class="if-rail console-rail" aria-label="Primary areas">
                    <a class="if-rail__logo console-rail__logo" href="{{ route('console.dashboard') }}" title="Melfina dashboard" aria-label="Melfina dashboard">
                        <svg class="h-5 w-5" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                            <path d="M24 4 L28 16 L44 20 L28 24 L24 44 L20 24 L4 20 L20 16 Z" stroke="currentColor" stroke-width="2.5" fill="none"/>
                            <circle cx="24" cy="20" r="3" fill="currentColor"/>
                        </svg>
                    </a>
                    @foreach ($railItems() as $item)
                        <a class="if-rail__button{{ $item['active'] ? ' is-active' : '' }}" href="{{ $item['href'] }}"
                            title="{{ $item['label'] }}" aria-label="{{ $item['label'] }}"
                            @if($item['active']) aria-current="page" @endif>
                            <span aria-hidden="true">{{ $item['glyph'] }}</span>
                        </a>
                    @endforeach
                    <span class="if-rail__spacer"></span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="if-rail__button console-rail__logout" title="Log out" aria-label="Log out">
                            <span aria-hidden="true">⏻</span>
                        </button>
                    </form>
                </nav>

                <aside class="if-context-nav console-context" aria-label="{{ $areaTitle }} navigation">
                    <div class="if-context-nav__head">
                        <div class="min-w-0">
                            <div class="if-context-nav__title">{{ $areaTitle }}</div>
                            <div class="if-caption">{{ $areaSubtitle }}</div>
                        </div>
                        <button type="button" id="console-collapse-nav" class="if-button if-button--ghost if-button--icon if-button--sm" aria-label="Collapse navigation" title="Collapse navigation">⇤</button>
                    </div>
                    <div class="if-context-nav__scroll">
                        @foreach ($sections as $section)
                            <div class="if-context-nav__section">{{ $section['title'] }}</div>
                            @foreach ($section['items'] as $item)
                                <a class="if-context-nav__item{{ $item['active'] ? ' is-active' : '' }}" href="{{ $item['href'] }}"
                                    @if($item['active']) aria-current="page" @endif>
                                    <span class="console-nav-static__icon{{ $item['create'] ? ' is-create' : '' }}" aria-hidden="true">
                                        <span>{{ $item['icon'] }}</span>
                                        @if ($item['create'])
                                            <span class="console-nav-static__plus">+</span>
                                        @endif
                                    </span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        @endforeach

                        @php
                            $entityIcons = [
                                \App\Support\ConsoleNavigation::TYPE_AGENT => '◈',
                                \App\Support\ConsoleNavigation::TYPE_KNOWLEDGE => '✦',
                                \App\Support\ConsoleNavigation::TYPE_SHARED => '▤',
                                \App\Support\ConsoleNavigation::TYPE_GROUP => '◍',
                            ];
                        @endphp
                        @foreach ($entitySections as $section)
                            <div class="if-context-nav__section">{{ $section['title'] }}</div>
                            @foreach ($section['items'] as $item)
                                <x-console-nav-entity
                                    :type="$item['type']"
                                    :id="$item['id']"
                                    :href="$item['href']"
                                    :label="$item['label']"
                                    :meta="$item['meta']"
                                    :icon="$entityIcons[$item['type']] ?? '◇'"
                                    :starred="$item['starred']"
                                    :active="$item['active']" />
                            @endforeach
                        @endforeach
                    </div>
                    <div class="console-context__footer">
                        <span class="console-context__user">{{ auth()->user()->email }}</span>
                    </div>
                </aside>

                <main class="if-rail-content">
                    <header class="if-rail-content__bar console-topbar">
                        <div class="if-crumbs">
                            <span>MELFINA</span>
                            <span>/</span>
                            @if ($area !== 'overview')
                                <strong>{{ $areaTitle }}</strong>
                                @if ($title && $title !== $areaTitle)
                                    <span>/</span>
                                    <strong>{{ $title }}</strong>
                                @endif
                            @else
                                <strong>{{ $title ?: $areaTitle }}</strong>
                            @endif
                        </div>
                        <div class="if-row">
                            <button type="button" id="console-expand-nav" class="if-button if-button--sm" hidden>Show navigation</button>
                            <span class="if-badge if-badge--running">{{ strtoupper($area) }}</span>
                        </div>
                    </header>

                    <div class="console-content{{ $wide ? ' console-content--wide' : '' }}">
                        @if ($agent)
                            @php
                                $agentTabs = [
                                    ['label' => 'About', 'route' => route('console.agents.show', $agent), 'active' => request()->routeIs('console.agents.show') || request()->routeIs('console.agents.edit')],
                                    ['label' => 'Instructions', 'route' => route('console.agents.instructions.edit', $agent), 'active' => request()->routeIs('console.agents.instructions.*')],
                                    ['label' => 'Persona', 'route' => route('console.agents.persona.edit', $agent), 'active' => request()->routeIs('console.agents.persona.*')],
                                    ['label' => 'Files', 'route' => route('console.files.show', $agent), 'active' => request()->routeIs('console.files.*')],
                                    ['label' => 'Preview', 'route' => route('console.agents.preview', $agent), 'active' => request()->routeIs('console.agents.preview')],
                                    ['label' => 'Connect', 'route' => route('console.agents.connect', $agent), 'active' => request()->routeIs('console.agents.connect')],
                                ];
                            @endphp
                            <nav class="console-agent-tabs" aria-label="Agent sections">
                                @foreach ($agentTabs as $tab)
                                    <a href="{{ $tab['route'] }}"
                                        class="{{ $tab['active'] ? 'is-active' : '' }}"
                                        @if($tab['active']) aria-current="page" @endif>
                                        {{ strtoupper($tab['label']) }}
                                    </a>
                                @endforeach
                            </nav>
                        @endif

                        {{ $slot }}
                    </div>
                </main>
            </div>
        @endif

        @auth
            {{-- m-auto restores the UA's margin:auto dialog centering that
                 the Tailwind preflight margin reset strips away. --}}
            <dialog id="melfina-confirm"
                class="m-auto w-[min(24rem,90vw)] border border-border bg-panel p-0 text-cream backdrop:bg-void/80"
                style="border-radius: var(--radius-console)">
                <form method="dialog" class="p-5">
                    <p class="font-mono text-xs tracking-[0.16em] text-amber">CONFIRM</p>
                    <p id="melfina-confirm-message" class="mt-3 text-sm text-steel"></p>
                    <div class="mt-5 flex justify-end gap-2">
                        <button value="cancel"
                            class="border border-border bg-void px-3 py-1.5 font-mono text-xs text-steel hover:border-steel hover:text-cream"
                            style="border-radius: var(--radius-console)">cancel</button>
                        <button id="melfina-confirm-yes" value="default"
                            class="border border-amber bg-amber px-3 py-1.5 font-mono text-xs font-semibold text-void hover:bg-amber-dim"
                            style="border-radius: var(--radius-console)">confirm</button>
                    </div>
                </form>
            </dialog>
        @endauth
    </body>
</html>
