<?php

use App\Mcp\MemoryContract;
use App\Mcp\PluginRepo;
use App\Mcp\Servers\MelfinaServer;
use App\Models\Agent;
use Laravel\Mcp\Server\Attributes\Instructions;

beforeEach(function () {
    $this->agent = Agent::factory()->withKey()->create(['name' => 'nav-brain']);
});

it('exposes the memory-routing contract on MCP initialize', function () {
    $instructions = mcpCall('initialize', [], 'melf_testkey')
        ->assertOk()
        ->json('result.instructions');

    expect($instructions)->toBe(MemoryContract::SERVER)
        ->and($instructions)->toContain('Memory routing:')
        ->and($instructions)->toContain('private files (write_file) are the default')
        ->and($instructions)->toContain('recommendation is not a decision')
        ->and($instructions)->toContain('no proposal queue')
        ->and($instructions)->toContain('no owner-approval step')
        ->and($instructions)->toContain('score based on recorded assertions by author')
        ->and($instructions)->toContain('skip reasserting it from evidence already recorded')
        ->and($instructions)->not->toContain('await owner approval');
});

it('wires initialize instructions from MemoryContract, not a second copy', function () {
    $fromAttribute = collect(
        (new ReflectionClass(MelfinaServer::class))->getAttributes(Instructions::class)
    )->first()?->newInstance()->value;

    expect($fromAttribute)->toBe(MemoryContract::SERVER);
});

it('exposes routing guidance on write and knowledge tool descriptions through MCP', function () {
    $tools = collect(mcpCall('tools/list', ['per_page' => 50], 'melf_testkey')
        ->assertOk()
        ->json('result.tools'))
        ->keyBy('name');

    $expected = [
        'write_file' => MemoryContract::WRITE_FILE,
        'write_file_binary' => MemoryContract::WRITE_FILE_BINARY,
        'write_shared' => MemoryContract::WRITE_SHARED,
        'knowledge_lookup' => MemoryContract::KNOWLEDGE_LOOKUP,
        'knowledge_search' => MemoryContract::KNOWLEDGE_SEARCH,
        'knowledge_upsert' => MemoryContract::KNOWLEDGE_UPSERT,
        'knowledge_connect' => MemoryContract::KNOWLEDGE_CONNECT,
    ];

    foreach ($expected as $name => $description) {
        expect($tools[$name]['description'])->toBe($description);
    }

    expect($tools['write_file']['description'])->toContain('working notes')
        ->and($tools['write_shared']['description'])->toContain('not itself canonical structured knowledge')
        ->and($tools['knowledge_upsert']['description'])->toContain('recommendation is not a decision')
        ->and($tools['knowledge_upsert']['description'])->toContain('no proposal queue')
        ->and($tools['knowledge_connect']['description'])->toContain('co-occurrence in a discussion is not a relationship')
        ->and($tools['knowledge_connect']['description'])->toContain('skip if this same evidence (source) is already recorded')
        ->and($tools['knowledge_connect']['description'])->toContain('score based on recorded assertions by author')
        ->and($tools['knowledge_connect']['description'])->not->toContain('Confidence rises when other agents independently assert')
        ->and($tools['knowledge_connect']['description'])->toContain('no owner-approval step')
        ->and($tools['knowledge_lookup']['description'])->toContain('not working notes')
        ->and($tools['knowledge_search']['description'])->toContain('Working notes live in files');
});

it('lists the same routing descriptions on the HTTP tool surface', function () {
    $tools = collect($this->getJson('/api/tools', [
        'Authorization' => 'Bearer melf_testkey',
    ])->assertOk()->json('tools'))->keyBy('name');

    expect($tools['write_file']['description'])->toBe(MemoryContract::WRITE_FILE)
        ->and($tools['knowledge_upsert']['description'])->toBe(MemoryContract::KNOWLEDGE_UPSERT)
        ->and($tools['knowledge_connect']['description'])->toBe(MemoryContract::KNOWLEDGE_CONNECT);
});

it('interpolates the shared routing bullets into every umbrella skill variant', function () {
    $repos = app(PluginRepo::class);
    $list = MemoryContract::skillToolList();

    expect($repos->umbrellaSkill($this->agent))->toContain($list)
        ->and($repos->fleetUmbrellaSkill())->toContain($list)
        ->and($repos->publicPackageFiles()['skills/melfina/SKILL.md'])->toContain($list)
        ->and($list)->toContain('Default home for working notes')
        ->and($list)->toContain('not itself canonical structured knowledge')
        ->and($list)->toContain('Write only independently supported facts')
        ->and($list)->toContain('skip reasserting a link from evidence already recorded')
        ->and($list)->toContain('score based on recorded assertions by author');
});
