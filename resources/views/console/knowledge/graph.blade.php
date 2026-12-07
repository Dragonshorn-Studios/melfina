<x-console-layout :title="'Knowledge graph'" :wide="true">
    <div class="kg-mobile-unsupported" role="status">
        <p class="kg-sidebar-label">KNOWLEDGE GRAPH</p>
        <p>The constellation explorer needs a desktop viewport. Open this page on a larger screen to pan, search, and inspect the graph.</p>
    </div>

    <div class="kg-shell">
        <div id="knowledge-graph" class="kg-stage"
            data-focus="{{ $focusId ?? '' }}"
            data-link="{{ $linkId ?? '' }}">
            @if (session('status'))
                <p class="kg-flash text-amber">{{ session('status') }}</p>
            @endif
            @error('link')
                <p class="kg-flash text-danger">{{ $message }}</p>
            @enderror

            <div class="kg-actions">
                <a href="{{ route('console.knowledge.index') }}">entries</a>
                <span aria-current="page">graph</span>
                <button id="kg-refresh" type="button" title="Reload the graph from the server">refresh</button>
            </div>

            <svg class="kg-svg" viewBox="0 0 1200 760" preserveAspectRatio="none" role="group" aria-label="Knowledge constellation" tabindex="0"></svg>

            <div class="kg-toolbar">
                <label class="kg-search">
                    <span class="kg-search__label">Search</span>
                    <input id="kg-search" type="search" list="kg-search-results" autocomplete="off" spellcheck="false"
                        placeholder="Entity, type, or summary">
                </label>
                <span id="kg-search-count" class="kg-search-count">{{ count($snapshot['nodes']) }} entities</span>
                <datalist id="kg-search-results" class="hidden"></datalist>
            </div>

            <div class="kg-controls" aria-label="Graph view controls">
                <button type="button" id="kg-zoom-out" title="Zoom out" aria-label="Zoom out">−</button>
                <button type="button" id="kg-zoom-in" title="Zoom in" aria-label="Zoom in">+</button>
                <button type="button" id="kg-fit" title="Fit graph" aria-label="Fit graph">⌂</button>
            </div>

            <p class="kg-help">drag canvas to pan · wheel/pinch to zoom · click a node or edge</p>
            <p class="kg-legend">AMBER permanent · STEEL inferred · DASHED low confidence · RED disputed</p>

            @if ($snapshot['nodes'] === [])
                <p class="pointer-events-none absolute inset-0 flex items-center justify-center font-mono text-xs text-steel">No entities yet — create one from the inspector, or wait for an agent to upsert.</p>
            @endif
        </div>

        <aside class="kg-sidebar" aria-label="Entity list and inspector">
            <section class="kg-inspector" aria-live="polite">
                <div id="kg-inspect-empty" class="kg-inspector-empty">
                    <p class="kg-sidebar-label">INSPECTOR</p>
                    <p>Select an entity in the list or on the canvas. The graph keeps its layout stable, so selection only moves the viewport — it never rearranges the constellation under you.</p>
                    <p class="font-mono text-xs text-steel/60">F focus · +/− zoom · 0 fit · Esc clear · Delete remove selection</p>
                </div>

                <div id="kg-inspect-node" class="hidden space-y-4">
                    <div>
                        <p class="kg-sidebar-label">ENTITY</p>
                        <div class="mt-2 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p id="kg-node-name" class="kg-entity-title"></p>
                                <p id="kg-node-meta" class="mt-1 text-sm text-steel"></p>
                            </div>
                            <a id="kg-node-edit" href="#" class="shrink-0 font-mono text-[11px] text-amber hover:text-cream">edit</a>
                        </div>
                        <p id="kg-node-summary" class="mt-3 text-sm text-steel"></p>
                    </div>
                    <div class="kg-inspector-section">
                        <p id="kg-node-degree" class="kg-sidebar-label"></p>
                        <ul id="kg-node-neighbors" class="kg-neighbors"></ul>
                    </div>
                </div>

                <div id="kg-inspect-link" class="hidden space-y-4">
                    <div>
                        <p class="kg-sidebar-label">LINK</p>
                        <p class="kg-link-sentence">
                            <button type="button" id="kg-link-from" class="kg-ref" data-kg-nav="entity" disabled></button>
                            <span id="kg-link-label" class="kg-link-predicate"></span>
                            <button type="button" id="kg-link-to" class="kg-ref" data-kg-nav="entity" disabled></button>
                        </p>
                        <p id="kg-link-meta" class="kg-link-meta"></p>
                    </div>

                    <section id="kg-link-metadata" class="kg-inspector-section hidden" aria-label="Relationship metadata">
                        <p class="kg-sidebar-label">Metadata</p>
                        <dl id="kg-link-metadata-list" class="kg-kv"></dl>
                        <div id="kg-link-metadata-nested" class="kg-kv-nested"></div>
                    </section>

                    <section id="kg-link-evidence" class="kg-inspector-section" aria-label="Relationship observations">
                        <p class="kg-sidebar-label">Observations &amp; provenance</p>
                        <p id="kg-link-evidence-hint" class="hidden"></p>
                        <p id="kg-link-evidence-empty" class="kg-evidence-empty">No observation metadata on this link.</p>
                        <div id="kg-link-latest" class="kg-provenance hidden">
                            <p id="kg-link-latest-head" class="kg-provenance__head"></p>
                            <p id="kg-link-latest-note" class="kg-provenance__note"></p>
                        </div>
                        <details id="kg-link-history" class="kg-history hidden">
                            <summary>View history</summary>
                            <ol id="kg-link-observations" class="kg-observations"></ol>
                        </details>
                    </section>

                    <form id="kg-fix-form" method="POST" action="{{ route('api.knowledge.links.update', ['link' => 0]) }}" class="space-y-2" data-ajax="true">
                        @csrf
                        <label class="kg-field">
                            from
                            <input id="kg-fix-from" type="text" name="from" maxlength="200" required>
                        </label>
                        <label class="kg-field">
                            predicate
                            <select id="kg-fix-predicate" name="predicate">
                                @foreach ($predicates as $p)
                                    <option value="{{ $p }}">{{ $p }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="kg-field">
                            to
                            <input id="kg-fix-to" type="text" name="to" maxlength="200" required>
                        </label>
                        <button type="submit" class="kg-secondary-button">fix link</button>
                    </form>

                    <div class="flex flex-wrap gap-2">
                        <form id="kg-confirm-form" method="POST" action="{{ route('api.knowledge.links.confirm', ['link' => 0]) }}" data-ajax="true">
                            @csrf
                            <button type="submit" class="kg-primary-button">confirm</button>
                        </form>
                        <form id="kg-permanent-form" method="POST" action="{{ route('api.knowledge.links.permanent', ['link' => 0]) }}" data-ajax="true">
                            @csrf
                            <input type="hidden" name="permanent" value="1">
                            <button type="submit" class="kg-secondary-button border-amber text-amber">mark permanent</button>
                        </form>
                        <form id="kg-unpermanent-form" method="POST" action="{{ route('api.knowledge.links.permanent', ['link' => 0]) }}" class="hidden" data-ajax="true">
                            @csrf
                            <input type="hidden" name="permanent" value="0">
                            <button type="submit" class="kg-secondary-button">lift lock</button>
                        </form>
                        <form id="kg-retract-form" method="POST" action="{{ route('api.knowledge.links.retract', ['link' => 0]) }}" data-ajax="true">
                            @csrf
                            <button type="submit" class="font-mono text-xs text-danger hover:text-cream">retract</button>
                        </form>
                    </div>
                </div>
            </section>

            <section class="kg-entities">
                <div class="kg-entities__head">
                    <p class="kg-sidebar-label">ENTITIES</p>
                    <span id="kg-entity-count" class="font-mono text-[10px] text-steel"></span>
                </div>
                <div id="kg-entity-list" class="kg-entity-list">
                    @foreach ($snapshot['nodes'] as $entry)
                        <button type="button" class="kg-entity-row" data-entity-id="{{ $entry['id'] }}"
                            data-search="{{ \Illuminate\Support\Str::lower($entry['name'].' '.$entry['type'].' '.($entry['summary'] ?? '')) }}">
                            <span class="kg-entity-row__name">{{ $entry['name'] }}</span>
                            <span class="kg-entity-row__meta">{{ $entry['type'] }}</span>
                        </button>
                    @endforeach
                </div>
            </section>

            <details class="kg-disclosure">
                <summary>NEW LINK</summary>
                <form id="kg-new-link-form" method="POST" action="{{ route('api.knowledge.links.store') }}" class="mt-3 space-y-2" data-ajax="true">
                    @csrf
                    <label class="kg-field">
                        from
                        <input id="kg-new-from" type="text" name="from" list="kg-names" required maxlength="200">
                    </label>
                    <label class="kg-field">
                        predicate
                        <select name="predicate" required>
                            @foreach ($predicates as $p)
                                <option value="{{ $p }}" @selected($p === 'related_to')>{{ $p }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="kg-field">
                        to
                        <input type="text" name="to" list="kg-names" required maxlength="200">
                    </label>
                    <label class="kg-field">
                        note
                        <input type="text" name="note" maxlength="500">
                    </label>
                    <label class="flex items-center gap-2 font-mono text-[10px] text-steel">
                        <input type="checkbox" name="create_missing" value="1" class="accent-amber">
                        create missing ends as concepts
                    </label>
                    <button type="submit" class="kg-primary-button">write link</button>
                </form>
            </details>

            <details class="kg-disclosure">
                <summary>NEW ENTITY</summary>
                <form id="kg-new-entity-form" method="POST" action="{{ route('api.knowledge.entries.store') }}" class="mt-3 space-y-2" data-ajax="true">
                    @csrf
                    <label class="kg-field">
                        name
                        <input type="text" name="name" required maxlength="200">
                    </label>
                    <label class="kg-field">
                        type
                        <select name="type" required>
                            @foreach ($types as $t)
                                <option value="{{ $t }}">{{ $t }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="kg-field">
                        summary
                        <input type="text" name="summary" maxlength="500">
                    </label>
                    <button type="submit" class="kg-secondary-button">create entity</button>
                </form>
            </details>
        </aside>
    </div>

    <datalist id="kg-names">
        @foreach ($entries as $entry)
            <option value="{{ $entry->name }}"></option>
        @endforeach
    </datalist>

    <script type="application/json" id="kg-data">@json($snapshot)</script>
</x-console-layout>
