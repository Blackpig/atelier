<?php

use Symfony\Component\Finder\Finder;

arch('no debugging calls are left in the package')
    ->expect('BlackpigCreatif\Atelier')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump']);

it('never logs block content at info or debug level', function (): void {
    $offenders = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__) . '/src')->name('*.php') as $file) {
        if (preg_match('/Log::(info|debug)\(|logger\(/', $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
