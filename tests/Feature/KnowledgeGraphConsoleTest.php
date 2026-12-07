<?php

use App\Models\KnowledgeAuthorKind;
use App\Models\KnowledgeEntry;
use App\Models\KnowledgeLink;
use App\Models\KnowledgePredicate;
use App\Models\User;
use App\Services\KnowledgeGraph;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->graph = app(KnowledgeGraph::class);
    $this->yukine = KnowledgeEntry::factory()->create([
        'name' => 'Yukine', 'name_lower' => 'yukine', 'type' => 'project', 'summary' => 'Discord bridge',
    ]);
    $this->botbox = KnowledgeEntry::factory()->create([
        'name' => 'Botbox', 'name_lower' => 'botbox', 'type' => 'service', 'summary' => 'home server',
    ]);
});

function graphRoot(string $html): DOMElement
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $root = $dom->getElementById('knowledge-graph');

    expect($root)->not->toBeNull();

    return $root;
}

it('renders the constellation with entities and the inspect chrome', function () {
    $this->actingAs($this->owner)
        ->get(route('console.knowledge.graph'))
        ->assertOk()
        ->assertSee('Constellation')
        ->assertSee('Yukine')
        ->assertSee('NEW LINK')
        ->assertSee('NEW ENTITY')
        ->assertSee('mark permanent');

    $this->actingAs($this->owner)
        ->get(route('console.knowledge.index'))
        ->assertOk()
        ->assertSee(route('console.knowledge.graph', ['focus' => $this->yukine->id]), false);
});

it('creates an entity from the graph and returns to the constellation', function () {
    $response = $this->actingAs($this->owner)
        ->post(route('console.knowledge.store'), [
            'name' => 'Shiori',
            'type' => 'project',
            'summary' => 'another mind',
            'return' => 'graph',
        ]);

    $entry = KnowledgeEntry::query()->where('name_lower', 'shiori')->sole();
    expect($entry->name)->toBe('Shiori');
    $response->assertRedirect(route('console.knowledge.graph', ['focus' => $entry->id]));
});

it('is owner-only', function () {
    $plain = User::factory()->create();

    $this->actingAs($plain)->get(route('console.knowledge.graph'))->assertForbidden();
});

it('points the constellation forms at the json api', function () {
    $this->actingAs($this->owner)
        ->get(route('console.knowledge.graph'))
        ->assertOk()
        ->assertSee(route('api.knowledge.entries.store'), false)
        ->assertSee(route('api.knowledge.links.store'), false)
        ->assertSee(route('api.knowledge.links.retract', ['link' => 0]), false)
        ->assertSee('list="kg-search-results"', false);
});

it('keeps the markup the viewer reads in place', function () {
    // The viewer looks these ids up by name and rewrites the `/0`
    // placeholder in the link actions with the selected link id. A renamed
    // id silently disables a button; a changed action shape sends every
    // link action to id 0.
    $response = $this->actingAs($this->owner)
        ->get(route('console.knowledge.graph'))
        ->assertOk();

    foreach ([
        'kg-search', 'kg-search-results', 'kg-data', 'kg-refresh',
        'kg-new-entity-form', 'kg-new-link-form', 'kg-new-from',
        'kg-fix-form', 'kg-confirm-form', 'kg-permanent-form',
        'kg-unpermanent-form', 'kg-retract-form',
        'kg-inspect-empty', 'kg-inspect-node', 'kg-inspect-link',
        'kg-node-edit', 'kg-entity-list', 'kg-entity-count', 'kg-search-count',
        'kg-zoom-in', 'kg-zoom-out', 'kg-fit',
        'kg-node-neighbors', 'kg-link-from', 'kg-link-to',
        'kg-link-observations', 'kg-link-evidence-empty',
        'kg-link-metadata', 'kg-link-metadata-list', 'kg-link-metadata-nested',
        'kg-link-latest', 'kg-link-latest-head', 'kg-link-latest-note',
        'kg-link-history', 'kg-link-history-summary',
    ] as $id) {
        $response->assertSee('id="'.$id.'"', false);
    }

    // The CSRF token the viewer sends back on writes.
    $response->assertSee('name="csrf-token"', false);

    // The action templates the viewer rewrites per link.
    $response->assertSee(route('api.knowledge.links.update', ['link' => 0]), false)
        ->assertSee(route('api.knowledge.links.confirm', ['link' => 0]), false)
        ->assertSee(route('api.knowledge.links.permanent', ['link' => 0]), false)
        ->assertSee(route('api.knowledge.links.retract', ['link' => 0]), false);
});

it('renders a csrf token inside every form on the page', function () {
    $html = $this->actingAs($this->owner)
        ->get(route('console.knowledge.graph'))
        ->assertOk()
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    // An opening tag that is not closed swallows the token input into the
    // form's attribute list, and the form then submits without one.
    foreach ([
        'kg-fix-form', 'kg-confirm-form', 'kg-permanent-form',
        'kg-unpermanent-form', 'kg-retract-form',
        'kg-new-link-form', 'kg-new-entity-form',
    ] as $id) {
        $tokens = $xpath->query("//form[@id='{$id}']//input[@name='_token']");

        expect($tokens->length)->toBe(1);
    }
});

it('sends the viewer writes in a shape php can parse', function () {
    $source = file_get_contents(resource_path('js/knowledge-graph.js'));

    // PHP only fills the input bag for POST and for url-encoded bodies - a
    // multipart PUT arrives empty, so the fix request has to go as JSON.
    preg_match('/async handleFixLinkSubmit.*?\n    \},/s', $source, $matches);
    $fixHandler = $matches[0] ?? '';

    expect($fixHandler)->toContain('getJsonHeaders()')
        // Reading the form's fields with FormData is fine; sending it as
        // the request body is what php never parses.
        ->and($fixHandler)->not->toContain('body: new FormData(form)');

    // A freshly created entry is not in the snapshot yet, so focusNode has
    // to reload instead of giving up on an unknown id.
    preg_match('/    focusNode\(nodeId\).*?\n    \},/s', $source, $matches);
    $focus = $matches[0] ?? '';

    expect($focus)->toContain('this.loadData(nodeId)')
        ->and($focus)->toContain('this.selectNode(laid)')
        ->and($focus)->not->toContain('if (!node) return;');
});

it('keeps a focus-less graph load unfocused', function () {
    $root = graphRoot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph'))
            ->assertOk()
            ->getContent(),
    );

    expect($root->getAttribute('data-focus'))->toBe('')
        ->and($root->getAttribute('data-link'))->toBe('');
});

it('opens with a numeric link that exists in the snapshot', function () {
    $this->graph->connect('grokbot', KnowledgeAuthorKind::Agent, 'Yukine', 'Botbox', KnowledgePredicate::RunsOn);
    $link = KnowledgeLink::query()->sole();

    $root = graphRoot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph', ['link' => $link->id]))
            ->assertOk()
            ->getContent(),
    );

    expect($root->getAttribute('data-link'))->toBe((string) $link->id);
});

it('ignores a non-numeric or unknown link query on the graph page', function () {
    $this->graph->connect('grokbot', KnowledgeAuthorKind::Agent, 'Yukine', 'Botbox', KnowledgePredicate::RunsOn);
    $link = KnowledgeLink::query()->sole();

    $malicious = graphRoot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph', ['link' => '../entries/'.$this->yukine->id]))
            ->assertOk()
            ->getContent(),
    );

    expect($malicious->getAttribute('data-link'))->toBe('')
        ->and($malicious->getAttribute('data-focus'))->toBe('');

    $encoded = graphRoot(
        $this->actingAs($this->owner)
            ->get('/console/knowledge/graph?link='.urlencode('../entries/'.$this->yukine->id))
            ->assertOk()
            ->getContent(),
    );

    expect($encoded->getAttribute('data-link'))->toBe('');

    $unknown = graphRoot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph', ['link' => 999999999]))
            ->assertOk()
            ->getContent(),
    );

    expect($unknown->getAttribute('data-link'))->toBe('')
        ->and($link->exists)->toBeTrue()
        ->and(KnowledgeEntry::query()->find($this->yukine->id))->not->toBeNull();
});

function graphSnapshot(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $data = $dom->getElementById('kg-data');

    expect($data)->not->toBeNull();

    $snapshot = json_decode($data->textContent, true);

    expect($snapshot)->toBeArray();

    return $snapshot;
}

it('embeds observation metadata on snapshot links', function () {
    $this->graph->connect(
        author: 'grokbot',
        authorKind: KnowledgeAuthorKind::Agent,
        from: 'Yukine',
        to: 'Botbox',
        predicate: KnowledgePredicate::RelatedTo,
        note: 'Married in the wiki',
        data: ['relationship' => 'spouse'],
        source: 'wiki/people.md',
    );

    $snapshot = graphSnapshot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph'))
            ->assertOk()
            ->getContent(),
    );

    expect($snapshot['links'][0]['observations'][0]['note'])->toBe('Married in the wiki')
        ->and($snapshot['links'][0]['observations'][0]['source'])->toBe('wiki/people.md')
        ->and($snapshot['links'][0]['observations'][0]['data'])->toBe(['relationship' => 'spouse']);
});

it('embeds an empty observations list when a snapshot link has none', function () {
    KnowledgeLink::factory()->create([
        'from_entry_id' => $this->yukine->id,
        'to_entry_id' => $this->botbox->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);

    $snapshot = graphSnapshot(
        $this->actingAs($this->owner)
            ->get(route('console.knowledge.graph'))
            ->assertOk()
            ->getContent(),
    );

    expect($snapshot['links'][0]['observations'])->toBe([]);
});

it('keeps navigation controls out of the mutation forms', function () {
    $html = $this->actingAs($this->owner)
        ->get(route('console.knowledge.graph'))
        ->assertOk()
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//button[@id="kg-link-from" and @type="button"]')->length)->toBe(1)
        ->and($xpath->query('//button[@id="kg-link-to" and @type="button"]')->length)->toBe(1)
        ->and($xpath->query('//form[@id="kg-fix-form"]//*[@id="kg-link-from"]')->length)->toBe(0)
        ->and($xpath->query('//form[@id="kg-fix-form"]//*[@id="kg-link-to"]')->length)->toBe(0);
});

it('navigates the inspector by stable ids without rewriting untrusted text as html', function () {
    $source = file_get_contents(resource_path('js/knowledge-graph.js'));

    preg_match('/    async init\(rootElement\).*?\n    \},/s', $source, $matches);
    $init = $matches[0] ?? '';
    expect($init)->toContain('this.parseInitialData()')
        ->and($init)->toContain('this.state.snapshotLoaded')
        ->and($init)->toContain('this.finishInitialView()')
        ->and($init)->toContain('this.loadData(this.state.focusId)');

    preg_match('/    parseInitialData\(\).*?\n    \},/s', $source, $matches);
    $parse = $matches[0] ?? '';
    expect($parse)->toContain('this.toLink(link)')
        ->and($parse)->toContain('this.state.snapshotLoaded = true');

    preg_match('/    async loadData\(focusId = null\).*?\n    \},/s', $source, $matches);
    $load = $matches[0] ?? '';
    expect($load)->toContain('this.toLink(link)')
        ->and($load)->toContain('this.finishInitialView()');

    preg_match('/    toLink\(dataLink\).*?\n    \},/s', $source, $matches);
    $toLink = $matches[0] ?? '';
    expect($toLink)->toContain('Array.isArray(dataLink.observations)')
        ->and($toLink)->toContain('dataLink.observation_count')
        ->and($toLink)->toContain('dataLink.observations.length');

    preg_match('/    openEntityById\(id\).*?\n    \},/s', $source, $matches);
    $openEntity = $matches[0] ?? '';
    expect($openEntity)->toContain('this.numericId(id)')
        ->and($openEntity)->toContain('this.selectNode(node)')
        ->and($openEntity)->toContain('this.focusNode(nodeId)')
        ->and($openEntity)->not->toContain('applyForceLayout');

    preg_match('/    openLinkById\(id\).*?\n    \},/s', $source, $matches);
    $openLink = $matches[0] ?? '';
    expect($openLink)->toContain('this.numericId(id)')
        ->and($openLink)->toContain('this.selectLink(link)')
        ->and($openLink)->not->toContain('this.loadData');

    preg_match('/    renderNeighborRow\(node, link\).*?\n    \},/s', $source, $matches);
    $row = $matches[0] ?? '';
    expect($row)->toContain("type = 'button'")
        ->and($row)->toContain('dataset.linkId')
        ->and($row)->toContain('dataset.entityId')
        ->and($row)->toContain('textContent')
        ->and($row)->toContain('→ ${link.predicate} →')
        ->and($row)->toContain("'↗'")
        ->and($row)->not->toContain("outgoing ? 'out' : 'in'")
        ->and($row)->not->toContain('innerHTML');

    preg_match('/    bindEndpointButton\(button, entityId, name\).*?\n    \},/s', $source, $matches);
    $bind = $matches[0] ?? '';
    expect($bind)->toContain('this.numericId(entityId)')
        ->and($bind)->toContain('dataset.entityId')
        ->and($bind)->toContain('textContent');

    preg_match('/    renderObservation\(observation\).*?\n    \},/s', $source, $matches);
    $observation = $matches[0] ?? '';
    expect($observation)->toContain('textContent')
        ->and($observation)->not->toContain('innerHTML');

    preg_match('/    renderJsonBlock\(label, value\).*?\n    \},/s', $source, $matches);
    $json = $matches[0] ?? '';
    expect($json)->toContain('pre.textContent')
        ->and($json)->not->toContain('innerHTML');

    preg_match('/    renderObservations\(link\).*?\n    \},/s', $source, $matches);
    $renderObservations = $matches[0] ?? '';
    expect($renderObservations)->toContain("empty.classList.toggle('hidden', observations.length > 0)")
        ->and($renderObservations)->toContain("history.classList.toggle('hidden', observations.length === 0)")
        ->and($renderObservations)->toContain('history.open = false')
        ->and($renderObservations)->toContain('View history · ${shown} of ${total}')
        ->and($renderObservations)->toContain('this.renderMetadata(latest?.data)')
        ->and($renderObservations)->toContain('list.replaceChildren()');

    preg_match('/    renderMetadata\(data\).*?\n    \},/s', $source, $matches);
    $metadata = $matches[0] ?? '';
    expect($metadata)->toContain('textContent')
        ->and($metadata)->not->toContain('innerHTML')
        ->and($metadata)->toContain("typeof value === 'object'")
        ->and($metadata)->toContain('complex.push')
        ->and($metadata)->toContain('scalars.push')
        ->and($metadata)->toContain('this.renderJsonBlock(key, value)')
        ->and($metadata)->toContain('dd.textContent = String(value)');

    preg_match('/    async handleConfirmLinkSubmit\(e\).*?\n    \},/s', $source, $matches);
    $confirm = $matches[0] ?? '';
    expect($confirm)->toContain('link.observations = data.link.observations')
        ->and($confirm)->toContain('link.observation_count')
        ->and($confirm)->toContain('this.showLink(link)');

    preg_match('/    async handlePermanentLinkSubmit\(e, isPermanent\).*?\n    \},/s', $source, $matches);
    $permanent = $matches[0] ?? '';
    expect($permanent)->toContain('link.observations = data.link.observations')
        ->and($permanent)->toContain('link.observation_count')
        ->and($permanent)->toContain('this.showLink(link)');
});
