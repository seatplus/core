<?php

use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Jobs\Middleware\FailAfterDeadline;
use Symfony\Component\Finder\Finder;

dataset('concrete ESI jobs', function () {
    $sources = dirname(__DIR__, 3).'/src';

    foreach (Finder::create()->files()->name('*.php')->in("{$sources}/Jobs")->sortByName() as $file) {
        $class = 'Seatplus\\Eveapi\\'.str_replace('/', '\\', substr($file->getPathname(), strlen($sources) + 1, -4));

        if (is_subclass_of($class, EsiJob::class) && ! new ReflectionClass($class)->isAbstract()) {
            yield $class => [$class];
        }
    }
});

it('checks the deadline before any other middleware', function (string $class) {
    $job = new ReflectionClass($class)->newInstanceWithoutConstructor();

    expect(head($job->middleware()))->toBeInstanceOf(FailAfterDeadline::class);
})->with('concrete ESI jobs');
