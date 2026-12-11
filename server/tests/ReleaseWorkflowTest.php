<?php

use Fleetbase\Quickbooks\Tests\Support\DocsSource;
use Symfony\Component\Yaml\Yaml;

test('a tag release publishes only after the main check and both test workflows', function () {
    $deploy = Yaml::parse(DocsSource::text('.github/workflows/deploy.yml'));
    $jobs   = $deploy['jobs'];
    $check  = implode("\n", array_column($jobs['check']['steps'], 'run'));

    expect($jobs['php_tests']['uses'])->toBe('./.github/workflows/server.yml')
        ->and($jobs['ember_tests']['uses'])->toBe('./.github/workflows/ember.yml')
        ->and($jobs['ember_tests']['with']['test_only'])->toBeTrue()
        ->and($jobs['check']['steps'][0]['with']['fetch-depth'])->toBe(0)
        ->and($check)->toContain('git merge-base --is-ancestor HEAD origin/main');
    expect($jobs['npmjs']['needs'])->toBe(['check', 'php_tests', 'ember_tests'])
        // The prebuilt engine is built on the newest Fleetbase and must still mount in the oldest one.
        ->and($jobs['runtime_engine']['uses'])->toBe('./.github/workflows/runtime-engine.yml')
        ->and($jobs['registry_publish']['needs'])->toBe(['check', 'php_tests', 'ember_tests', 'runtime_engine']);
});

test('the test workflows can be called by the release and keep their own triggers', function (string $file) {
    $workflow = Yaml::parse(DocsSource::text('.github/workflows/' . $file));
    $on       = $workflow['on'];

    expect($on)->toHaveKeys(['push', 'pull_request', 'workflow_call'])
        ->and($on['push']['branches'])->toBe(['main'])
        ->and($on['pull_request']['branches'])->toBe(['main'])
        ->and($workflow['permissions'])->toBe(['contents' => 'read']);
})->with(['server.yml', 'ember.yml']);

test('the GitHub Packages publish skips when the release calls the Ember tests', function () {
    $ember   = Yaml::parse(DocsSource::text('.github/workflows/ember.yml'));
    $publish = $ember['jobs']['github_publish'];

    expect($publish['if'])->toContain('!inputs.test_only')
        ->and($publish['permissions'])->toBe(['contents' => 'read', 'packages' => 'write']);
});

test('release workflows grant least privilege and pin the registry tools', function () {
    $release  = Yaml::parse(DocsSource::text('.github/workflows/create-release.yml'));
    $deploy   = Yaml::parse(DocsSource::text('.github/workflows/deploy.yml'));
    $publish  = $deploy['jobs']['registry_publish'];
    $actions  = array_column($publish['steps'], 'uses');
    $isCli    = static fn ($uses): bool => str_starts_with((string) $uses, 'fleetbase/fleetbase-cli/action@');
    $cli      = array_values(array_filter($actions, $isCli));

    expect($release['permissions'])->toBe(['contents' => 'read'])
        ->and($release['jobs']['create']['permissions'])->toBe(['contents' => 'write'])
        ->and($deploy['permissions'])->toBe(['contents' => 'read'])
        // Trusted publishing: the job asks for an OIDC token and holds no registry secret.
        ->and($publish['permissions'])->toBe(['contents' => 'read', 'id-token' => 'write'])
        ->and(json_encode($publish))->not->toContain('secrets.')
        ->and($cli)->toHaveCount(1)
        ->and($cli[0])->toMatch('/^fleetbase\/fleetbase-cli\/action@[0-9a-f]{40}( #.*)?$/');
});

test('the GitHub Release and the GitHub Packages publish'
. ' also run only for a tag on main', function (string $file, string $job) {
    $workflow = Yaml::parse(DocsSource::text('.github/workflows/' . $file));
    $steps    = $workflow['jobs'][$job]['steps'];
    $runs     = implode("\n", array_column($steps, 'run'));

    expect($steps[0]['with']['fetch-depth'] ?? null)->toBe(0)
        ->and($runs)->toContain('git merge-base --is-ancestor HEAD origin/main');
})->with([
    ['create-release.yml', 'create'],
    ['ember.yml', 'github_publish'],
]);

test('every workflow declares token permissions', function () {
    $files = DocsSource::files('.github/workflows/*.yml');
    $open  = [];
    foreach ($files as $file) {
        $workflow = Yaml::parse(DocsSource::text('.github/workflows/' . basename($file)));
        $jobs     = is_array($workflow['jobs'] ?? null) === true ? $workflow['jobs'] : [];
        $everyJob = $jobs !== [] && array_filter($jobs, static fn ($job): bool => !isset($job['permissions'])) === [];
        if (isset($workflow['permissions']) === false && $everyJob === false) {
            $open[] = basename($file);
        }
    }

    expect($files)->not->toBe([])
        ->and($open)->toBe([]);
});

test('the prebuilt engine is built on Fleetbase v0.9.4 and checked in the v0.9.0 console', function () {
    $deploy  = Yaml::parse(DocsSource::text('.github/workflows/deploy.yml'));
    $runtime = Yaml::parse(DocsSource::text('.github/workflows/runtime-engine.yml'));
    $on      = $runtime['on'];

    // v0.9.4 (ember-core 0.4.3) builds the release; v0.9.0 is the oldest console it has to mount in.
    expect($deploy['env']['FLEETBASE_REF'])->toBe('v0.9.4')
        ->and($runtime['env']['FLEETBASE_REF'])->toBe('${{ inputs.fleetbase_ref || \'v0.9.4\' }}')
        ->and($runtime['env']['HOST_REF'])->toBe('v0.9.0')
        ->and($on['workflow_dispatch']['inputs']['fleetbase_ref']['default'])->toBe('v0.9.4')
        ->and($on)->toHaveKey('workflow_call')
        ->and($on['pull_request']['branches'])->toBe(['main']);
});

test('the runtime engine check mounts the release in a console built from HOST_REF', function () {
    $runtime = Yaml::parse(DocsSource::text('.github/workflows/runtime-engine.yml'));
    $steps   = $runtime['jobs']['mount']['steps'];
    $refs    = array_map(
        static fn (array $step): ?string => $step['with']['ref'] ?? null,
        array_filter($steps, static fn (array $step): bool => ($step['with']['repository'] ?? null) === 'fleetbase/fleetbase')
    );

    expect(array_values($refs))->toBe(['${{ env.HOST_REF }}', '${{ env.FLEETBASE_REF }}']);
});

test('the test and lint workflows run only for main', function () {
    $eslint = Yaml::parse(DocsSource::text('.github/workflows/eslint.yml'));

    expect($eslint['on']['push']['branches'])->toBe(['main'])
        ->and($eslint['on']['pull_request']['branches'])->toBe(['main']);
});
