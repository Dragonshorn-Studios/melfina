<?php

use App\Models\AgentPlatform;
use App\Support\AgentReachability;

it('maps grok-bot to the local channel', function () {
    expect(AgentReachability::channel(AgentPlatform::GrokBot->value))->toBe('local');
});

it('maps other to the imppost channel', function () {
    expect(AgentReachability::channel(AgentPlatform::Other->value))->toBe('imppost');
});

it('maps a missing or non-closed platform to unknown, never local', function (?string $platform) {
    expect(AgentReachability::channel($platform))->toBe('unknown');
})->with([
    'null' => [null],
    'empty' => [''],
    'melfina' => ['melfina'],
    'grok' => ['grok'],
    'grokbot' => ['grokbot'],
    'local' => ['local'],
    'imppost' => ['imppost'],
    'mixed-case grok-bot' => ['Grok-Bot'],
]);
