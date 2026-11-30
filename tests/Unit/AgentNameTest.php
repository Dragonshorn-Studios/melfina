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
        ->and(AgentName::claim("\u{FF2D}iyu"))->toBe('miyu')
        ->and(AgentName::claim('Imp Ticketodziób'))->toBe('imp ticketodziób');
});

it('stores the folded Latin display form including diacritics and inner spaces', function () {
    expect(AgentName::display(' Miyu '))->toBe('Miyu')
        ->and(AgentName::display("\u{FF2D}iyu"))->toBe('Miyu')
        ->and(AgentName::display('Próbniczek'))->toBe('Próbniczek')
        ->and(AgentName::display(' Imp Ticketodziób '))->toBe('Imp Ticketodziób')
        ->and(AgentName::display('Imp Pilnowacz Impów'))->toBe('Imp Pilnowacz Impów')
        ->and(AgentName::display("\u{FB01}ru"))->toBe('firu');
});

it('rejects names that expand past the column length under NFKC', function () {
    expect(fn () => AgentName::display(str_repeat("\u{FB03}", AgentName::MAX_LENGTH)))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects names whose case-fold exceeds the name_key column', function () {
    $name = str_repeat('İ', AgentName::MAX_LENGTH);

    expect(mb_strlen($name))->toBe(AgentName::MAX_LENGTH)
        ->and(mb_strlen(mb_strtolower($name, 'UTF-8')))->toBeGreaterThan(AgentName::MAX_LENGTH)
        ->and(fn () => AgentName::display($name))->toThrow(InvalidArgumentException::class)
        ->and(fn () => AgentName::claim($name))->toThrow(InvalidArgumentException::class);
});

it('rejects invalid UTF-8 instead of throwing past the caller', function () {
    $name = "ab\xFF";

    expect(fn () => AgentName::fold($name))->toThrow(InvalidArgumentException::class, 'This name contains characters that are not allowed.')
        ->and(fn () => AgentName::display($name))->toThrow(InvalidArgumentException::class)
        ->and(fn () => AgentName::claim($name))->toThrow(InvalidArgumentException::class);
});

it('rejects control, zero-width, bidi, mixed scripts, and doubled spaces', function (string $name) {
    expect(fn () => AgentName::display($name))
        ->toThrow(InvalidArgumentException::class, 'This name contains characters that are not allowed.');
})->with([
    'zero-width' => ["Mi\u{200B}yu"],
    'cyrillic-i' => ["M\u{0456}yu"],
    'greek-omicron' => ["M\u{03BF}yu"],
    'mixed-script' => ['Miю'],
    'double-space' => ['Imp  Ticketodziób'],
    'empty' => ['   '],
    'control' => ["Miyu\u{0007}"],
    'bidi' => ["Miyu\u{202E}uyi"],
]);
