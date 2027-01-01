<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

it('leads from the login page to the privacy page and back', function (string $device) {
    $page = deviceVisit($device, '/login');
    $page->waitForText('Sign in');
    $page->click('Privacy');
    $page->waitForText('The operator has not provided any contact details.');

    expect(firstLevelHeadings($page))->toBe(['Privacy'])
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
    snap($page, "privacy-{$device}");

    $page->click('Go back home');
    $page->waitForText('Sign in');
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('publishes the details of the operator as plain text', function (string $device) {
    actingAsSuperuser();

    $page = deviceVisit($device, route('settings.privacy', absolute: false));
    $page->waitForText('The privacy page does not yet say');
    expect($page->script("document.querySelector('#text').value"))->toContain('Legal basis:');
    snap($page, "privacy-settings-{$device}");

    $page->fill('#name', 'Jita Bears');
    $page->fill('#contact', 'privacy@example.com');
    $page->fill('#text', "First line\n<img src=x onerror=\"window.injected = true\">");
    $page->click('Save');
    waitUntil($page, "document.querySelector('[data-test=missing-operator]') === null");

    $page->click('Show the privacy page');
    $page->waitForText('Contact: privacy@example.com');
    $page->assertSee('<img src=x onerror="window.injected = true">');
    expect($page->script('window.injected === undefined'))->toBeTrue()
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
})->with(['desktop', 'iphone']);

it('links the privacy page from the user settings', function () {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    $page->waitForText('Show the privacy page');
    $page->click('Show the privacy page');
    $page->waitForText('Operator of this instance');
    $page->assertNoSmoke();
});
