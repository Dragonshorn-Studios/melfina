<?php

use App\Support\AgentName;
use InvalidArgumentException;

it('folds trim and NFKC', function () {
    expect(AgentName::fold(' Miyu '))->toBe('Miyu')
        ->and(AgentName::fold("\u{FF2D}iyu"))->toBe('Miyu');
});

it('builds a lowercase claim from the folded name', function () {
    expect(AgentName::claim('Miyu'))->toBe('miyu')
        ->and(AgentName::claim(' Miyu '))->toBe('miyu')
        ->and(AgentName::claim("\u{FF2D}iyu"))->toBe('miyu');
});

it('stores the folded ASCII display form', function () {
    expect(AgentName::display(' Miyu '))->toBe('Miyu')
        ->and(AgentName::display("\u{FF2D}iyu"))->toBe('Miyu');
});

it('rejects control, zero-width, and non-ASCII lookalikes', function (string $name) {
    expect(fn () => AgentName::display($name))
        ->toThrow(InvalidArgumentException::class, 'This name contains characters that are not allowed.');
})->with([
    'zero-width' => ["Mi\u{200B}yu"],
    'cyrillic-i' => ["M\u{0456}yu"],
    'empty' => ['   '],
    'control' => ["Miyu\u{0007}"],
]);
