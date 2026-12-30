<?php

use App\Support\Scribe\StableExamples;

/*
 * Ticket #792: Scribe examples derived from the current time or with real looking domains become fixed and fictitious,
 * so the generated contract is the same on every run.
 */

it('turns a date example of the current time into the fixed moment, in the same format', function (string $format) {
    expect(StableExamples::stable(date($format)))->toBe(date($format, StableExamples::FIXED_TIMESTAMP));
})->with(['Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d', 'H:i']);

it('keeps dates that are not the current time and other values', function () {
    expect(StableExamples::stable('2026-02-01'))->toBe('2026-02-01')
        ->and(StableExamples::stable('101'))->toBe('101')
        ->and(StableExamples::stable(42))->toBe(42)
        ->and(StableExamples::stable(null))->toBeNull();
});

it('gives faker URLs the reserved example host and keeps fictitious ones', function () {
    expect(StableExamples::stable('http://www.bailey.biz/quos-velit.html'))->toBe('http://www.example.com/quos-velit.html')
        ->and(StableExamples::stable('https://forms.example.com/f/1'))->toBe('https://forms.example.com/f/1')
        ->and(StableExamples::stable('https://crm.example.test/api'))->toBe('https://crm.example.test/api')
        ->and(StableExamples::stable(['https://real-domain.nl/x', 'tekst']))->toBe(['https://www.example.com/x', 'tekst']);
});
