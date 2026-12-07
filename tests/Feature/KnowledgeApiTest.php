<?php

use App\Models\KnowledgeAuthorKind;
use App\Models\KnowledgeEntry;
use App\Models\KnowledgeEntryRedirect;
use App\Models\KnowledgeIdentifier;
use App\Models\KnowledgeLink;
use App\Models\KnowledgeLinkStatus;
use App\Models\KnowledgeObservation;
use App\Models\KnowledgeObservationKind;
use App\Models\KnowledgePredicate;
use App\Models\User;
use App\Services\KnowledgeGraph;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();

    // Create test entries
    $this->yukine = KnowledgeEntry::factory()->create([
        'name' => 'Yukine', 'name_lower' => 'yukine', 'type' => 'project',
        'summary' => 'Discord bridge',
    ]);

    $this->botbox = KnowledgeEntry::factory()->create([
        'name' => 'Botbox', 'name_lower' => 'botbox', 'type' => 'service',
        'summary' => 'home server',
    ]);

    $this->melfina = KnowledgeEntry::factory()->create([
        'name' => 'Melfina', 'name_lower' => 'melfina', 'type' => 'project',
        'summary' => 'Imp brain',
    ]);

    // Create a link
    $this->link = KnowledgeLink::factory()->create([
        'from_entry_id' => $this->yukine->id,
        'to_entry_id' => $this->botbox->id,
        'predicate' => KnowledgePredicate::RunsOn,
        'confidence' => 500,
        'permanent' => false,
        'disputed' => false,
        'status' => 'active',
    ]);
});

it('returns graph data with nodes and links', function () {
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph'))
        ->assertOk()
        ->assertJsonStructure([
            'nodes' => [
                '*' => ['id', 'name', 'type', 'summary'],
            ],
            'links' => [
                '*' => ['id', 'from', 'to', 'predicate', 'confidence', 'permanent', 'disputed', 'observations', 'observation_count'],
            ],
        ])
        ->assertJsonCount(3, 'nodes');
});

it('returns filtered graph when focus is specified', function () {
    // With focus on Yukine and 1 hop, should return Yukine and Botbox
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph', ['focus' => $this->yukine->id, 'hops' => 1]))
        ->assertOk()
        ->assertJsonStructure([
            'nodes',
            'links',
        ])
        ->assertJsonFragment(['name' => 'Yukine'])
        ->assertJsonFragment(['name' => 'Botbox']);
});

it('searches knowledge entries by query', function () {
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.entries.search', ['q' => 'yukine']))
        ->assertOk()
        ->assertJsonStructure([
            'results' => [
                '*' => ['id', 'name', 'type'],
            ],
        ])
        ->assertJsonFragment(['name' => 'Yukine']);
});

it('searches knowledge entries with limit', function () {
    // Create more entries
    for ($i = 0; $i < 5; $i++) {
        KnowledgeEntry::factory()->create([
            'name' => 'Entry'.$i, 'name_lower' => 'entry'.$i, 'type' => 'concept',
            'summary' => 'Test entry',
        ]);
    }

    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.entries.search', ['q' => 'entry', 'limit' => 3]))
        ->assertOk()
        ->assertJsonCount(3, 'results');
});

it('creates a new knowledge entry via API', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'New Entry',
            'type' => 'concept',
            'summary' => 'A new concept',
        ])
        ->assertCreated()
        ->assertJsonStructure([
            'entry' => ['id', 'name', 'type', 'summary', 'version'],
            'message',
        ])
        ->assertJsonFragment(['name' => 'New Entry']);

    // Verify it was created
    $this->assertDatabaseHas('knowledge_entries', ['name' => 'New Entry']);
});

it('validates required fields when creating entry', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => '',
            'type' => '',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'type']);
});

it('creates a new knowledge link via API', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.store'), [
            'from' => 'Melfina',
            'to' => 'Yukine',
            'predicate' => 'related_to',
        ])
        ->assertCreated()
        ->assertJsonStructure([
            'link' => ['id', 'from', 'to', 'predicate', 'confidence', 'observations'],
            'message',
        ])
        ->assertJsonPath('link.observations.0.kind', 'link_assert')
        ->assertJsonPath('link.observations.0.author', 'owner');

    // Verify it was created
    $this->assertDatabaseHas('knowledge_links', [
        'from_entry_id' => $this->melfina->id,
        'to_entry_id' => $this->yukine->id,
    ]);

    $link = KnowledgeLink::query()
        ->where('from_entry_id', $this->melfina->id)
        ->where('to_entry_id', $this->yukine->id)
        ->sole();

    expect($link->predicate)->toBe(KnowledgePredicate::RelatedTo)
        ->and($link->permanent)->toBeFalse()
        ->and($link->confidence)->toBeGreaterThanOrEqual(900);
});

it('does not spawn a node when an endpoint is missing', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.store'), [
            'from' => 'Yukine',
            'to' => 'No Such Host',
            'predicate' => 'runs_on',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('link');

    expect(KnowledgeLink::query()->count())->toBe(1)
        ->and(KnowledgeEntry::query()->where('name_lower', 'no such host')->exists())->toBeFalse();
});

it('validates required fields when creating link', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.store'), [
            'from' => '',
            'to' => '',
            'predicate' => '',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from', 'to', 'predicate']);
});

it('deletes a knowledge entry via API', function () {
    $this->actingAs($this->owner)
        ->deleteJson(route('api.knowledge.entries.destroy', ['entry' => $this->yukine->id]))
        ->assertOk()
        ->assertJsonStructure([
            'message',
        ]);

    // Verify it was deleted
    $this->assertDatabaseMissing('knowledge_entries', ['id' => $this->yukine->id]);
});

it('keeps a retracted link retracted when an agent re-asserts it', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.retract', ['link' => $this->link->id]))
        ->assertOk()
        ->assertJsonPath('link.status', 'retracted');

    app(KnowledgeGraph::class)->connect(
        'grokbot',
        KnowledgeAuthorKind::Agent,
        'Yukine',
        'Botbox',
        KnowledgePredicate::RunsOn,
    );

    expect($this->link->fresh()->status)->toBe(KnowledgeLinkStatus::Retracted)
        ->and($this->link->fresh()->confidence)->toBe(0)
        ->and(KnowledgeLink::query()->whereKey($this->link->id)->exists())->toBeTrue();
});

it('mounts the knowledge api under the versioned path', function () {
    // routes/api.php is mounted with the `api` prefix already applied, so
    // the group must not repeat it — otherwise the viewer calls /api/v1/...
    // and every request 404s against /api/api/v1/...
    expect(route('api.knowledge.graph'))->toBe(url('/api/v1/knowledge/graph'))
        ->and(route('api.knowledge.entries.store'))->toBe(url('/api/v1/knowledge/entries'))
        ->and(route('api.knowledge.links.confirm', ['link' => 7]))->toBe(url('/api/v1/knowledge/links/7/confirm'));

    $uris = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->all();

    expect($uris)->not->toContain('api/api/v1/knowledge/graph');
});

it('is owner-only', function () {
    $plain = User::factory()->create();

    $this->actingAs($plain)
        ->getJson(route('api.knowledge.graph'))
        ->assertForbidden();

    $this->actingAs($plain)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'Sneaky',
            'type' => 'concept',
        ])
        ->assertForbidden();
});

it('rejects guests', function () {
    $this->getJson(route('api.knowledge.graph'))->assertUnauthorized();

    $this->postJson(route('api.knowledge.entries.store'), [
        'name' => 'Sneaky',
        'type' => 'concept',
    ])->assertUnauthorized();
});

it('throttles the api to 60 requests a minute', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->actingAs($this->owner)
            ->getJson(route('api.knowledge.graph'))
            ->assertOk();
    }

    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph'))
        ->assertStatus(429);
});

it('keeps the session-authenticated api under csrf protection', function () {
    // The knowledge api authenticates with the owner session, so it runs in
    // the web middleware group and must not be exempted from CSRF. The
    // key-authenticated surfaces (api/tools, api/files, api/admin) never
    // enter that group, so they need no exemption.
    $excluded = app(PreventRequestForgery::class)->getExcludedPaths();

    expect($excluded)->not->toContain('api/*')
        ->and(collect($excluded)->contains(fn ($uri) => str_starts_with((string) $uri, 'api/')))->toBeFalse();
});

it('clamps the graph node limit', function () {
    $now = now();
    $rows = [];

    for ($i = 0; $i < 505; $i++) {
        $rows[] = [
            'name' => "Bulk {$i}",
            'name_lower' => "bulk {$i}",
            'type' => 'concept',
            'aliases' => '[]',
            'summary' => '',
            'state' => '',
            'related' => '[]',
            'updated_by' => 'owner',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    KnowledgeEntry::query()->insert($rows);

    // The service only truncates when the graph is larger than the limit,
    // so the cap has to be observable to be worth pinning.
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph', ['limit' => 99999]))
        ->assertOk()
        ->assertJsonCount(500, 'nodes');
});

it('clamps the graph hop depth', function () {
    $chain = collect(range(1, 8))->map(fn (int $i) => KnowledgeEntry::factory()->create([
        'name' => "Chain {$i}",
        'name_lower' => "chain {$i}",
        'type' => 'concept',
    ]));

    foreach ($chain->slice(0, -1) as $index => $entry) {
        KnowledgeLink::factory()->create([
            'from_entry_id' => $entry->id,
            'to_entry_id' => $chain[$index + 1]->id,
            'predicate' => KnowledgePredicate::RelatedTo,
            'status' => 'active',
        ]);
    }

    // Eleven entries in total and a limit of ten: the focus path is what
    // applies the hop depth.
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph', [
            'focus' => $chain->first()->id,
            'hops' => 9999,
            'limit' => 10,
        ]))
        ->assertOk()
        ->assertJsonCount(6, 'nodes');
});

it('clamps the search page size', function () {
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.entries.search', ['q' => 'a', 'limit' => 5000]))
        ->assertOk()
        ->assertJsonPath('limit', 100);

    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.entries.search', ['q' => 'a', 'page' => 0]))
        ->assertOk()
        ->assertJsonPath('page', 1);
});

it('matches like wildcards in a search query literally', function () {
    KnowledgeEntry::factory()->create([
        'name' => 'Uptime 100%',
        'name_lower' => 'uptime 100%',
        'type' => 'concept',
    ]);

    // A bare wildcard must not turn into "match everything".
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.entries.search', ['q' => '%']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.name', 'Uptime 100%');
});

it('refuses to create an entry under the operator token', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'operator',
            'type' => 'person',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'name' => 'That name is reserved for the installation operator.',
        ]);
});

it('does not overwrite the bound operator when creating an entry', function () {
    $operator = KnowledgeEntry::factory()->create([
        'name' => 'Antoni',
        'name_lower' => 'antoni',
        'type' => 'person',
        'summary' => 'The owner',
    ]);

    $this->owner->update(['operator_entry_id' => $operator->id]);

    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'operator',
            'type' => 'project',
            'summary' => 'clobber attempt',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    // The bound operator entry must come out untouched.
    expect($operator->fresh()->type)->toBe('person')
        ->and($operator->fresh()->summary)->toBe('The owner')
        ->and($operator->fresh()->version)->toBe(1);
});

it('refuses to create an entry whose name resolves to an existing alias', function () {
    KnowledgeIdentifier::factory()->create([
        'entry_id' => $this->yukine->id,
        'value' => 'Yuki',
        'normalized_value' => 'yuki',
    ]);

    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'Yuki',
            'type' => 'person',
            'summary' => 'clobber attempt',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    // The aliased entry keeps its own content.
    expect($this->yukine->fresh()->type)->toBe('project')
        ->and($this->yukine->fresh()->summary)->toBe('Discord bridge');
});

it('confirms a link', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.confirm', ['link' => $this->link->id]))
        ->assertOk()
        ->assertJsonPath('link.id', $this->link->id);

    expect($this->link->fresh()->confidence)->toBeGreaterThanOrEqual(950);
});

it('locks and unlocks a link', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.permanent', ['link' => $this->link->id]), [
            'permanent' => true,
        ])
        ->assertOk()
        ->assertJsonPath('link.permanent', true)
        ->assertJsonPath('link.observations.0.kind', 'owner_permanent')
        ->assertJsonPath('link.observations.0.author', 'owner');

    expect($this->link->fresh()->permanent)->toBeTrue();

    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.permanent', ['link' => $this->link->id]), [
            'permanent' => false,
        ])
        ->assertOk()
        ->assertJsonPath('link.permanent', false)
        ->assertJsonPath('link.observations.0.kind', 'owner_unpermanent')
        ->assertJsonPath('link.observations.0.author', 'owner');

    expect($this->link->fresh()->permanent)->toBeFalse();
});

it('retracts a link', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.retract', ['link' => $this->link->id]))
        ->assertOk()
        ->assertJsonPath('link.status', 'retracted');

    expect($this->link->fresh()->status)->toBe(KnowledgeLinkStatus::Retracted);
});

it('reports a retract the graph refused', function () {
    // A second entry carrying the same name makes the retract ambiguous,
    // and the graph refuses it.
    KnowledgeIdentifier::factory()->create([
        'entry_id' => $this->melfina->id,
        'value' => 'Botbox',
        'normalized_value' => 'botbox',
    ]);

    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.retract', ['link' => $this->link->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('link');

    // The link is untouched — the API must not report a retract that did
    // not happen.
    expect($this->link->fresh()->status)->toBe(KnowledgeLinkStatus::Active);
});

it('tells the owner when a link end is ambiguous rather than missing', function () {
    $alex = KnowledgeEntry::factory()->create([
        'name' => 'Alex', 'name_lower' => 'alex', 'type' => 'person',
    ]);
    $alexandra = KnowledgeEntry::factory()->create([
        'name' => 'Alexandra', 'name_lower' => 'alexandra', 'type' => 'person',
    ]);
    KnowledgeIdentifier::factory()->create([
        'entry_id' => $alexandra->id,
        'value' => 'Alex',
        'normalized_value' => 'alex',
    ]);

    $this->actingAs($this->owner)
        ->putJson(route('api.knowledge.links.update', ['link' => $this->link->id]), [
            'from' => 'Yukine',
            'to' => 'Alex',
            'predicate' => 'runs_on',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('link');

    expect($this->link->fresh()->to_entry_id)->toBe($this->botbox->id)
        ->and($alex->id)->not->toBe($alexandra->id);
});

it('reports the real state after fixing a link', function () {
    $this->actingAs($this->owner)
        ->putJson(route('api.knowledge.links.update', ['link' => $this->link->id]), [
            'from' => 'Melfina',
            'to' => 'Botbox',
            'predicate' => 'runs_on',
        ])
        ->assertOk()
        ->assertJsonPath('link.from', 'Melfina')
        ->assertJsonPath('link.to', 'Botbox')
        ->assertJsonPath('link.observations.0.kind', 'link_fix')
        ->assertJsonPath('link.observations.0.author', 'owner');

    expect($this->link->fresh()->from_entry_id)->toBe($this->melfina->id);
});

it('does not let a fix certify a link or revive a retracted one', function () {
    // A link an agent asserted keeps the confidence it had: fixing the
    // endpoints is not an owner attestation.
    app(KnowledgeGraph::class)->connect(
        'grokbot',
        KnowledgeAuthorKind::Agent,
        'Yukine',
        'Botbox',
        KnowledgePredicate::RelatedTo,
    );

    $asserted = KnowledgeLink::query()
        ->where('predicate', KnowledgePredicate::RelatedTo->value)
        ->sole();

    $this->actingAs($this->owner)
        ->putJson(route('api.knowledge.links.update', ['link' => $asserted->id]), [
            'from' => 'Melfina',
            'to' => 'Botbox',
            'predicate' => 'related_to',
        ])
        ->assertOk()
        ->assertJsonPath('link.confidence', 220)
        ->assertJsonPath('link.status', 'active');

    // A retracted link stays retracted until the owner confirms it again.
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.retract', ['link' => $asserted->id]))
        ->assertOk()
        ->assertJsonPath('link.status', 'retracted');

    $this->actingAs($this->owner)
        ->putJson(route('api.knowledge.links.update', ['link' => $asserted->id]), [
            'from' => 'Yukine',
            'to' => 'Botbox',
            'predicate' => 'related_to',
        ])
        ->assertOk()
        ->assertJsonPath('link.status', 'retracted');

    expect($asserted->fresh()->confidence)->toBe(0);
});

it('refuses to delete an entry that is operator-bound', function () {
    $this->owner->update(['operator_entry_id' => $this->melfina->id]);

    $this->actingAs($this->owner)
        ->deleteJson(route('api.knowledge.entries.destroy', ['entry' => $this->melfina->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('delete');

    expect(KnowledgeEntry::query()->find($this->melfina->id))->not->toBeNull();
});

it('refuses to delete an entry that is part of a redirect', function () {
    KnowledgeEntryRedirect::factory()->create([
        'from_entry_id' => $this->yukine->id,
        'to_entry_id' => $this->melfina->id,
        'author' => 'owner',
    ]);

    $this->actingAs($this->owner)
        ->deleteJson(route('api.knowledge.entries.destroy', ['entry' => $this->yukine->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('delete');

    expect(KnowledgeEntry::query()->find($this->yukine->id))->not->toBeNull();
});

it('deletes an entry with its links and observations', function () {
    $this->actingAs($this->owner)
        ->deleteJson(route('api.knowledge.entries.destroy', ['entry' => $this->yukine->id]))
        ->assertOk();

    expect(KnowledgeEntry::query()->find($this->yukine->id))->toBeNull()
        ->and(KnowledgeLink::query()->where('from_entry_id', $this->yukine->id)->count())->toBe(0);
});

it('reports the related names that did not resolve', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'Bridge',
            'type' => 'concept',
            'related' => "Botbox\nGhost",
        ])
        ->assertCreated()
        ->assertJsonPath('unresolved_related', ['Ghost'])
        ->assertJsonFragment(['message' => 'Entry created, but these related names did not resolve: Ghost.']);
});

it('does not report a related name that resolved through an alias', function () {
    KnowledgeIdentifier::factory()->create([
        'entry_id' => $this->yukine->id,
        'value' => 'Yuki',
        'normalized_value' => 'yuki',
    ]);

    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'Bridge',
            'type' => 'concept',
            'related' => 'Yuki',
        ])
        ->assertCreated()
        ->assertJsonPath('unresolved_related', [])
        ->assertJsonPath('message', 'Entry created.');
});

it('maps related names onto related_to links', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.entries.store'), [
            'name' => 'Bridge',
            'type' => 'concept',
            'related' => "Botbox\nMelfina",
        ])
        ->assertCreated();

    $bridge = KnowledgeEntry::query()->where('name_lower', 'bridge')->sole();

    expect(KnowledgeLink::query()
        ->where('from_entry_id', $bridge->id)
        ->where('predicate', KnowledgePredicate::RelatedTo->value)
        ->count())->toBe(2);
});

it('includes observation metadata on graph links', function () {
    app(KnowledgeGraph::class)->connect(
        author: 'grokbot',
        authorKind: KnowledgeAuthorKind::Agent,
        from: 'Yukine',
        to: 'Botbox',
        predicate: KnowledgePredicate::RunsOn,
        note: 'Married in the wiki',
        data: ['relationship' => 'spouse'],
        source: 'wiki/people.md',
    );

    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph'))
        ->assertOk()
        ->assertJsonPath('links.0.observations.0.note', 'Married in the wiki')
        ->assertJsonPath('links.0.observations.0.source', 'wiki/people.md')
        ->assertJsonPath('links.0.observations.0.data.relationship', 'spouse');
});

it('includes an empty observations list when a graph link has none', function () {
    $this->actingAs($this->owner)
        ->getJson(route('api.knowledge.graph'))
        ->assertOk()
        ->assertJsonPath('links.0.observations', []);
});

it('returns observations after confirming a link', function () {
    $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.confirm', ['link' => $this->link->id]))
        ->assertOk()
        ->assertJsonPath('link.observations.0.kind', 'owner_confirm')
        ->assertJsonPath('link.observations.0.author', 'owner');
});

it('caps observation payloads on link writes', function () {
    for ($i = 0; $i < 25; $i++) {
        KnowledgeObservation::factory()->create([
            'link_id' => $this->link->id,
            'entry_id' => $this->yukine->id,
            'kind' => KnowledgeObservationKind::LinkAssert,
            'payload' => ['note' => 'n'.$i],
        ]);
    }

    $confirmed = $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.confirm', ['link' => $this->link->id]))
        ->assertOk()
        ->assertJsonPath('link.observation_count', 26)
        ->json('link.observations');

    expect($confirmed)->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($confirmed[0]['kind'])->toBe('owner_confirm')
        ->and($confirmed[0]['note'])->toBeNull();

    $locked = $this->actingAs($this->owner)
        ->postJson(route('api.knowledge.links.permanent', ['link' => $this->link->id]), [
            'permanent' => true,
        ])
        ->assertOk()
        ->json('link.observations');

    expect($locked)->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($locked[0]['kind'])->toBe('owner_permanent');

    $fixed = $this->actingAs($this->owner)
        ->putJson(route('api.knowledge.links.update', ['link' => $this->link->id]), [
            'from' => 'Yukine',
            'to' => 'Botbox',
            'predicate' => 'related_to',
        ])
        ->assertOk()
        ->json('link.observations');

    expect($fixed)->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($fixed[0]['kind'])->toBe('link_fix');
});
