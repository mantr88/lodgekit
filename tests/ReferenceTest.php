<?php

use Lodgekit\Support\Reference;

it('generates a 6 character reference using the allowed characters', function () {
    $allowed = 'BCDFGHJKMNPQRSTVWXZ23456789';

    for ($i = 0; $i < 20; $i++) {
        $ref = Reference::generate();

        expect(strlen($ref))->toBe(6);

        for ($j = 0; $j < 6; $j++) {
            expect(str_contains($allowed, $ref[$j]))->toBeTrue();
        }
    }
});

it('does not contain vowels or confusing characters', function () {
    $forbidden = ['A', 'E', 'I', 'O', 'U', '0', '1', 'L'];

    for ($i = 0; $i < 50; $i++) {
        $ref = Reference::generate();

        foreach ($forbidden as $char) {
            expect(str_contains($ref, $char))->toBeFalse();
        }
    }
});

it('normalises input by uppercasing and stripping whitespace and hyphens', function (string $input, string $expected) {
    expect(Reference::normalize($input))->toBe($expected);
})->with([
    ['bcdfgh', 'BCDFGH'],
    ['bcdf-23', 'BCDF23'],
    ['  bc 23-45  ', 'BC2345'],
    ['k-9-x-z-2-3', 'K9XZ23'],
]);
