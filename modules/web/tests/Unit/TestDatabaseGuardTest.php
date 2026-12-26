<?php

use Illuminate\Support\Env;

it('refuses to boot the application against a database that is not a test database', function () {
    $original = Env::get('DB_DATABASE');
    $_SERVER['DB_DATABASE'] = $_ENV['DB_DATABASE'] = 'seatplus';

    try {
        expect(fn () => $this->createApplication())->toThrow(RuntimeException::class, 'must end in "_test"');
    } finally {
        $_SERVER['DB_DATABASE'] = $_ENV['DB_DATABASE'] = $original;
    }
});
