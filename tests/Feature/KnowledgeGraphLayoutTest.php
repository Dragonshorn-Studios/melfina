<?php

use App\Models\KnowledgeAuthorKind;
use App\Models\KnowledgeEntry;
use App\Models\KnowledgeLink;
use App\Models\KnowledgeObservation;
use App\Models\KnowledgeObservationKind;
use App\Models\KnowledgePredicate;
use App\Models\User;
use App\Services\KnowledgeGraph;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->graph = app(KnowledgeGraph::class);
});

it('returns constellation with nodes and links', function () {
    $a = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);

    $b = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);

    $c = KnowledgeEntry::factory()->create([
        'name' => 'Node C', 'name_lower' => 'node c', 'type' => 'concept',
    ]);

    $this->graph->connect(
        author: 'owner',
        authorKind: KnowledgeAuthorKind::Owner,
        from: 'Node A',
        to: 'Node B',
        predicate: KnowledgePredicate::RelatedTo,
    );

    $this->graph->connect(
        author: 'owner',
        authorKind: KnowledgeAuthorKind::Owner,
        from: 'Node B',
        to: 'Node C',
        predicate: KnowledgePredicate::RelatedTo,
    );

    $constellation = $this->graph->constellation($a->id, 2, 10);

    expect($constellation['nodes'])->toHaveCount(3)
        ->and($constellation['links'])->toHaveCount(2);

    $nodeNames = array_column($constellation['nodes'], 'name');
    expect($nodeNames)->toContain('Node A')
        ->toContain('Node B')
        ->toContain('Node C');
});

it('limits the constellation to the requested hops', function () {
    // A chain of six, plus enough filler that the graph is larger than the
    // limit — only then does the focused walk decide what is visible.
    $chain = collect(range(1, 6))->map(fn (int $i) => KnowledgeEntry::factory()->create([
        'name' => "Node {$i}", 'name_lower' => "node {$i}", 'type' => 'concept',
    ]));

    foreach ($chain->slice(0, -1) as $index => $entry) {
        $this->graph->connect(
            author: 'owner',
            authorKind: KnowledgeAuthorKind::Owner,
            from: $entry->name,
            to: $chain[$index + 1]->name,
            predicate: KnowledgePredicate::RelatedTo,
        );
    }

    for ($i = 0; $i < 6; $i++) {
        KnowledgeEntry::factory()->create([
            'name' => "Filler {$i}", 'name_lower' => "filler {$i}", 'type' => 'concept',
        ]);
    }

    // One hop from the head of the chain: the head and its neighbour.
    $oneHop = $this->graph->constellation($chain->first()->id, 1, 5);
    expect($oneHop['nodes'])->toHaveCount(2);

    // Two hops: the head, its neighbour, and the one after.
    $twoHops = $this->graph->constellation($chain->first()->id, 2, 5);
    expect($twoHops['nodes'])->toHaveCount(3);

    // Five hops reach the end of a six-node chain.
    $fiveHops = $this->graph->constellation($chain->first()->id, 5, 5);
    expect($fiveHops['nodes'])->toHaveCount(5);
});

it('returns constellation with node limit', function () {
    for ($i = 0; $i < 10; $i++) {
        KnowledgeEntry::factory()->create([
            'name' => 'Node'.$i, 'name_lower' => 'node'.$i, 'type' => 'concept',
        ]);
    }

    $constellation = $this->graph->constellation(null, 2, 5);

    expect($constellation['nodes'])->toHaveCount(5);
});

it('returns full constellation when no focus specified', function () {
    $a = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);

    $b = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);

    $c = KnowledgeEntry::factory()->create([
        'name' => 'Node C', 'name_lower' => 'node c', 'type' => 'concept',
    ]);

    $this->graph->connect(
        author: 'owner',
        authorKind: KnowledgeAuthorKind::Owner,
        from: 'Node A',
        to: 'Node B',
        predicate: KnowledgePredicate::RelatedTo,
    );

    $this->graph->connect(
        author: 'owner',
        authorKind: KnowledgeAuthorKind::Owner,
        from: 'Node B',
        to: 'Node C',
        predicate: KnowledgePredicate::RelatedTo,
    );

    $constellation = $this->graph->constellation(null, 2, 10);

    $nodeNames = array_column($constellation['nodes'], 'name');
    expect($nodeNames)->toContain('Node A')
        ->toContain('Node B')
        ->toContain('Node C');
});

it('attaches observation metadata to constellation links', function () {
    KnowledgeEntry::factory()->create([
        'name' => 'Yukine', 'name_lower' => 'yukine', 'type' => 'project',
    ]);
    KnowledgeEntry::factory()->create([
        'name' => 'Botbox', 'name_lower' => 'botbox', 'type' => 'service',
    ]);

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

    $constellation = $this->graph->constellation();
    $observations = $constellation['links'][0]['observations'];

    expect($constellation['links'])->toHaveCount(1)
        ->and($observations)->toBeArray()
        ->and($observations)->toHaveCount(1)
        ->and($constellation['links'][0]['observation_count'])->toBe(1)
        ->and($observations[0]['kind'])->toBe('link_assert')
        ->and($observations[0]['author'])->toBe('grokbot')
        ->and($observations[0]['note'])->toBe('Married in the wiki')
        ->and($observations[0]['source'])->toBe('wiki/people.md')
        ->and($observations[0]['data'])->toBe(['relationship' => 'spouse']);
});

it('keeps constellation links usable when they have no observations', function () {
    $from = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);
    $to = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);
    KnowledgeLink::factory()->create([
        'from_entry_id' => $from->id,
        'to_entry_id' => $to->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);

    $constellation = $this->graph->constellation();

    expect($constellation['links'])->toHaveCount(1)
        ->and($constellation['links'][0]['observations'])->toBe([]);
});

it('caps constellation observations per link at the newest rows', function () {
    $from = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);
    $to = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);
    $link = KnowledgeLink::factory()->create([
        'from_entry_id' => $from->id,
        'to_entry_id' => $to->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);

    for ($i = 0; $i < 25; $i++) {
        KnowledgeObservation::factory()->create([
            'link_id' => $link->id,
            'entry_id' => $from->id,
            'kind' => KnowledgeObservationKind::LinkAssert,
            'payload' => ['note' => 'n'.$i],
        ]);
    }

    $observations = $this->graph->constellation()['links'][0]['observations'];

    expect($observations)->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($observations[0]['note'])->toBe('n24')
        ->and($this->graph->constellation()['links'][0]['observation_count'])->toBe(25);
});

it('caps constellation observations independently per link', function () {
    $a = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);
    $b = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);
    $c = KnowledgeEntry::factory()->create([
        'name' => 'Node C', 'name_lower' => 'node c', 'type' => 'concept',
    ]);
    $first = KnowledgeLink::factory()->create([
        'from_entry_id' => $a->id,
        'to_entry_id' => $b->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);
    $second = KnowledgeLink::factory()->create([
        'from_entry_id' => $b->id,
        'to_entry_id' => $c->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);

    foreach ([$first, $second] as $index => $link) {
        for ($i = 0; $i < 25; $i++) {
            KnowledgeObservation::factory()->create([
                'link_id' => $link->id,
                'entry_id' => $a->id,
                'kind' => KnowledgeObservationKind::LinkAssert,
                'payload' => ['note' => 'l'.$index.'n'.$i],
            ]);
        }
    }

    $links = collect($this->graph->constellation()['links'])->keyBy('id');

    expect($links[$first->id]['observations'])->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($links[$second->id]['observations'])->toHaveCount(KnowledgeGraph::OBSERVATION_LIMIT)
        ->and($links[$first->id]['observations'][0]['note'])->toBe('l0n24')
        ->and($links[$second->id]['observations'][0]['note'])->toBe('l1n24')
        ->and($links[$first->id]['observation_count'])->toBe(25)
        ->and($links[$second->id]['observation_count'])->toBe(25);
});

it('caps constellation observation rows in sql per link', function () {
    $from = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);
    $to = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);
    KnowledgeLink::factory()->create([
        'from_entry_id' => $from->id,
        'to_entry_id' => $to->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->graph->constellation();
    $sql = strtolower(collect(DB::getQueryLog())->pluck('query')->implode(' '));
    DB::disableQueryLog();

    expect($sql)->toContain('row_number');
});

it('wraps scalar observation data and drops empty notes', function () {
    $from = KnowledgeEntry::factory()->create([
        'name' => 'Node A', 'name_lower' => 'node a', 'type' => 'concept',
    ]);
    $to = KnowledgeEntry::factory()->create([
        'name' => 'Node B', 'name_lower' => 'node b', 'type' => 'concept',
    ]);
    $link = KnowledgeLink::factory()->create([
        'from_entry_id' => $from->id,
        'to_entry_id' => $to->id,
        'predicate' => KnowledgePredicate::RelatedTo,
    ]);
    $observation = KnowledgeObservation::factory()->create([
        'link_id' => $link->id,
        'entry_id' => $from->id,
        'payload' => ['data' => 'scalar', 'note' => '', 'event' => ''],
    ]);

    $serialized = KnowledgeGraph::serializeObservation($observation);

    expect($serialized['data'])->toBe(['value' => 'scalar'])
        ->and($serialized['note'])->toBeNull()
        ->and($serialized['event'])->toBeNull();
});
