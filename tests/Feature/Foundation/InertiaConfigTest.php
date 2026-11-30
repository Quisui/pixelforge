<?php

it('disables Inertia SSR by default when no environment setting exists', function () {
    $before = [$_ENV, $_SERVER];
    $processBefore = getenv('INERTIA_SSR_ENABLED');
    unset($_ENV['INERTIA_SSR_ENABLED'], $_SERVER['INERTIA_SSR_ENABLED']);
    putenv('INERTIA_SSR_ENABLED');

    try {
        $config = require config_path('inertia.php');
        expect($config['ssr']['enabled'])->toBeFalse();
    } finally {
        [$_ENV, $_SERVER] = $before;
        $processBefore === false ? putenv('INERTIA_SSR_ENABLED') : putenv('INERTIA_SSR_ENABLED='.$processBefore);
    }
});
