<?php

// The console sets user-select: none on html and body, so the Activity table must opt back in
// or its run errors cannot be selected and copied.

test('the Activity table allows text selection', function () {
    $css  = file_get_contents(dirname(__DIR__, 2) . '/addon/styles/quickbooks-engine.css');
    $view = file_get_contents(dirname(__DIR__, 2) . '/addon/components/quickbooks-activity.hbs');

    expect($view)->toContain('class="quickbooks-activity ')
        ->and($css)->toMatch('/\.quickbooks-activity\s*\{[^}]*\buser-select:\s*text;/');
});
