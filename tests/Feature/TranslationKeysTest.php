<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

it('has a German translation for every text', function () {
    $this->artisan('seatplus:i18n:missing-keys', ['--strict' => true])->assertSuccessful();
});

it('names the texts of the frontend and of PHP that a locale is missing', function () {
    $dir = sys_get_temp_dir().'/i18n-'.uniqid();
    File::ensureDirectoryExists($dir);
    File::put("{$dir}/xx.json", '{}');
    Lang::addJsonPath($dir);

    $this->artisan('seatplus:i18n:missing-keys', ['--strict' => true])
        ->expectsOutputToContain('  - Language')
        ->expectsOutputToContain('  - auth.login_welcome')
        ->expectsOutputToContain('  - auth::auth.login_failed')
        ->expectsOutputToContain('  - Access Control')
        ->expectsOutputToContain('  - Manage Recruitment')
        ->doesntExpectOutputToContain('  - web::auth.login_welcome')
        ->assertFailed();

    File::deleteDirectory($dir);
});
