<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Web\Models\Onboarding;
use Seatplus\Web\Models\Recruitment\Enlistment;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

it('walks through the four steps of the onboarding', function (string $device) {
    config(['web.config.ONBOARDING' => true]);
    $character = actingAsCharacter();
    $character->forceFill(['name' => 'Newcomer Jane'])->save();
    foreach (['user', 'character'] as $type) {
        Enlistment::query()->create(['corporation_id' => CorporationInfo::factory()->create()->corporation_id, 'type' => $type]);
    }
    cache()->flush();

    $page = deviceVisit($device, '/onboarding');

    foreach ([
        1 => ['Welcome Newcomer Jane', 'Next'],
        2 => ['Job Postings', 'Next'],
        3 => ['Add Characters', 'Next'],
        4 => ['Job Postings', 'Finish'],
    ] as $step => [$heading, $button]) {
        waitUntil($page, "(new URLSearchParams(location.search).get('step') ?? '1') === '{$step}'");
        waitUntil($page, 'document.body.innerText.includes('.json_encode($heading).')');

        expect(firstLevelHeadings($page))->toBe([$heading])
            ->and(duplicateIds($page))->toBe([])
            ->and($page->script("document.querySelectorAll('a[type]').length"))->toBe(0)
            ->and(sidewaysOverflow($page))->toBe([0, 0]);
        snap($page, "onboarding-step-{$step}-{$device}");

        $page->script("[...document.querySelectorAll('main :is(a, button)')].find((element) => element.textContent.trim() === '{$button}').click()");
    }

    waitUntil($page, "location.pathname === '/home'");
    $page->assertNoJavaScriptErrors();
    expect(Onboarding::query()->count())->toBe(2);
})->with(['desktop', 'iphone']);
