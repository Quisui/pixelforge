<?php

it('documents implemented controls with real paths and accepted MVP limits', function () {
    $path = base_path('SECURITY.md');
    expect(is_file($path))->toBeTrue();
    $text = file_get_contents($path);
    expect($text)->toContain('aligned with', 'ISO/IEC 27001:2022', 'Annex A', 'Known limits', 'docs/adr/0001-')
        ->not->toMatch('/\b(is|are|fully)\s+(compliant|certified)\b/i');
    preg_match_all('/`([^`]+\.(?:php|json|md))`/', $text, $paths);
    expect($paths[1])->not->toBeEmpty();
    foreach ($paths[1] as $code) {
        expect(is_file(base_path($code)), $code)->toBeTrue();
    }
    foreach (['5.15', '5.17', '5.34', '8.2', '8.3', '8.5', '8.8', '8.9', '8.12', '8.15', '8.24', '8.25', '8.26', '8.28'] as $control) {
        expect($text)->toContain('| '.$control.' ');
    }
    expect(file_get_contents(base_path('README.md')))->toContain('SECURITY.md');
});
