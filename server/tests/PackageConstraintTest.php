<?php

use Composer\Semver\Semver;
use Fleetbase\Quickbooks\Tests\Support\DocsSource;

// Fleetbase raises its own fleetbase/* requirements with each release; a range that
// excludes the next patch release stops `composer require` and the Docker start-up.
test('the Fleetbase package ranges accept the next releases of the same series', function (
    string $package,
    string $current,
    array $later,
    array $outside,
) {
    $composer   = json_decode(DocsSource::text('composer.json'), true);
    $constraint = $composer['require'][$package];

    expect(Semver::satisfies($current, $constraint))->toBeTrue();
    foreach ($later as $version) {
        expect(Semver::satisfies($version, $constraint))->toBeTrue();
    }
    foreach ($outside as $version) {
        expect(Semver::satisfies($version, $constraint))->toBeFalse();
    }
})->with([
    'ledger'   => ['fleetbase/ledger-api', '0.1.0', ['0.1.1', '0.1.30'], ['0.0.13', '0.2.0']],
    'fleetops' => ['fleetbase/fleetops-api', '0.7.1', ['0.7.2', '0.7.99'], ['0.6.75', '0.8.0']],
    // 2.0.1 is the first with Model::addSortHandler, which the QuickBooks table columns sort through.
    'core'     => ['fleetbase/core-api', '2.0.1', ['2.0.2', '2.1.0'], ['2.0.0', '1.6.74', '3.0.0']],
]);

// A package the engine imports at runtime must come with it; a devDependency is only there for its own tests.
test('every package the engine imports is a runtime dependency', function () {
    $package  = json_decode(DocsSource::text('package.json'), true);
    $declared = array_merge(array_keys($package['dependencies'] ?? []), array_keys($package['peerDependencies'] ?? []));
    $files    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DocsSource::path('addon')));
    $imported = [];
    foreach ($files as $file) {
        if ($file->isFile() === false || $file->getExtension() !== 'js') {
            continue;
        }
        preg_match_all("/from\\s+'([^'.][^']*)'/", (string) file_get_contents($file->getPathname()), $matches);
        foreach ($matches[1] as $spec) {
            $parts = explode('/', $spec);
            $name  = str_starts_with($spec, '@') === true ? $parts[0] . '/' . ($parts[1] ?? '') : $parts[0];
            if (str_starts_with($name, '@ember/') === false) {
                $imported[$name] = true;
            }
        }
    }

    expect(array_keys($imported))->toContain('ember-concurrency')
        ->and(array_values(array_diff(array_keys($imported), $declared)))->toBe([]);
});

// Fleetbase's own QuickBooks Online extension (fleetbase/quickbooks-api) has a service provider whose
// class name differs from ours only in letter case. PHP class names ignore case, so with both installed
// one extension silently never boots. Composer must refuse the pair, in either install order.
test('composer refuses to install Fleetbase\'s own QuickBooks extension beside this one', function () {
    $composer   = json_decode(DocsSource::text('composer.json'), true);
    $constraint = $composer['conflict']['fleetbase/quickbooks-api'] ?? null;

    expect($constraint)->toBeString();
    foreach (['0.1.0', '0.1.1', '0.2.0', '1.0.0'] as $version) {
        expect(Semver::satisfies($version, (string) $constraint))->toBeTrue();
    }
});
