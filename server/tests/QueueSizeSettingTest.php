<?php

use Fleetbase\Quickbooks\Support\SettingsKeys;
use Fleetbase\Quickbooks\Support\SettingsValidator;
use Fleetbase\Quickbooks\Support\SyncSettingsResolver;
use Fleetbase\Quickbooks\Tests\Support\DocsSource;

test('the sync settings are three groups: schedule, queue and retries', function () {
    expect(SettingsKeys::SCHEDULE_FIELDS)->toBe(['interval_minutes', 'periodic_interval_hours'])
        ->and(SettingsKeys::QUEUE_FIELDS)->toBe(['batch_size', 'queue_threshold'])
        ->and(SettingsKeys::RETRY_FIELDS)->toBe(['retry_limit', 'default_backoff_seconds']);

    $grouped = [...SettingsKeys::SCHEDULE_FIELDS, ...SettingsKeys::QUEUE_FIELDS, ...SettingsKeys::RETRY_FIELDS];
    expect(array_diff($grouped, SettingsKeys::SYNC_FIELDS))->toBe([])
        ->and(array_intersect($grouped, SettingsKeys::SYNC_FIELDS))->toHaveCount(count($grouped))
        ->and(array_unique($grouped))->toHaveCount(count($grouped));
});

test('the queue size defaults to 20 and the template and an organization copy can change it', function () {
    $resolver = new SyncSettingsResolver();
    $defaults = qbSettings();
    unset($defaults['queue_threshold']);

    expect($resolver->resolve([], [], $defaults)['queue_threshold'])->toBe(20)
        ->and(DocsSource::configLeaves()['sync.queue_threshold'])->toBe('20');

    $template = $resolver->resolve([], ['queue_threshold' => 8], $defaults);
    expect($template['queue_threshold'])->toBe(8)
        ->and($template['sources']['queue_threshold'])->toBe('admin');

    // The template is a copy source only: the organization's own value wins.
    $own = $resolver->resolve(['queue_threshold' => 3], ['queue_threshold' => 8], $defaults);
    expect($own['queue_threshold'])->toBe(3)
        ->and($resolver->resolve([], ['queue_threshold' => 0], $defaults)['queue_threshold'])->toBe(1);
});

test('the queue size must be a whole number of at least 1', function () {
    $validator = new SettingsValidator();

    expect($validator->syncErrors(qbSettings(['queue_threshold' => 1])))->toBe([])
        ->and($validator->syncErrors(qbSettings(['queue_threshold' => '12'])))->toBe([]);

    foreach ([0, -4, 'many', 2.5, null] as $bad) {
        $errors = $validator->syncErrors(qbSettings(['queue_threshold' => $bad]));
        expect(qbText($errors['queue_threshold']))->toBe('Enter a whole number of waiting changes, at least 1.');
    }
});
