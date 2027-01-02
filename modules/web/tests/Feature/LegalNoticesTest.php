<?php

use Inertia\Testing\AssertableInertia as Assert;

it('shows the legal notices without a login', function () {
    $this->get(route('legal-notices'))->assertInertia(fn (Assert $page) => $page
        ->component('LegalNotices')
        ->where('libraries_url', asset('build/licenses.txt')));
});
