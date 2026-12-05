<?php

use Fleetbase\Quickbooks\Tests\Support\RerailRules;

// .rerail/rules holds the rules Rerail runs; .rerail/drafts holds the same rule with the cases that
// prove it (`rerail rules test .rerail/drafts/<name>.json`). The two must not drift apart.

test('every rule has a draft and every draft has a rule', function () {
    expect(RerailRules::names('rules'))->not->toBe([])
        ->and(RerailRules::names('drafts'))->toBe(RerailRules::names('rules'));
});

test('a draft holds the committed rule and a case that is caught and one that passes', function (string $name) {
    $rule  = RerailRules::read('rules', $name);
    $draft = RerailRules::read('drafts', $name);

    expect($draft['kind'] ?? null)->toBe('code')
        ->and($draft['rule'] ?? null)->toBe($rule)
        ->and($draft['cases']['caught'] ?? [])->not->toBe([])
        ->and($draft['cases']['passed'] ?? [])->not->toBe([]);
})->with(RerailRules::names('rules'));

test('a rule is named after its file and has a title, a description and a message', function (string $name) {
    $rule = RerailRules::read('rules', $name);

    expect($rule['id'] ?? null)->toBe('local:' . $name)
        ->and($rule['format'] ?? null)->toBe('rerail.policy/v1')
        ->and($rule['title'] ?? '')->not->toBe('')
        ->and($rule['description'] ?? '')->not->toBe('')
        ->and($rule['clauses'][0]['violation']['message'] ?? '')->not->toBe('');
})->with(RerailRules::names('rules'));

test('no rule is set to block, so a steer stays advice', function (string $name) {
    expect(RerailRules::read('rules', $name)['mode'] ?? null)->toBe('steer');
})->with(RerailRules::names('rules'));
