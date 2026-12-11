<?php

// The console sets user-select: none on html and body, so every QuickBooks screen must opt back in
// or its errors, IDs and URLs cannot be selected and copied.

test('every QuickBooks screen allows text selection', function () {
    $root = dirname(__DIR__, 2);
    $css  = file_get_contents($root . '/addon/styles/quickbooks-engine.css');

    expect($css)->toMatch('/\.quickbooks-selectable\s*\{[^}]*\buser-select:\s*text;/');

    // The Activity table, the settings and connection card, the excluded customers block and the widget body.
    $views = ['quickbooks-activity', 'quickbooks-settings', 'quickbooks-company-settings', 'widget/quickbooks-sync'];
    foreach ($views as $view) {
        expect(file_get_contents($root . '/addon/components/' . $view . '.hbs'))
            ->toContain('quickbooks-selectable');
    }
});
