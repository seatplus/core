<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Skills\Skill;

require_once __DIR__.'/helpers.php';

/*
 * Character skills browser tests — run against the real assembled core app.
 *
 * Covers the deferred-props Skills view: the page renders one SkillsComponent per owned
 * character (getCharacterIds), and the skills/skillQueue data arrives as Inertia deferred props
 * keyed by character_id (resolved on a follow-up partial reload after the initial render, with a
 * pulsing skeleton fallback in the meantime). Skills group by type.group.name into CardWithHeader
 * cards; the queue lists items with a future finish_date. A user always sees their OWN characters'
 * skills, so no permission is granted. Provisioning comes from the suite helper actingAsCharacter()
 * (core tests/Pest.php).
 */

uses(RefreshDatabase::class);

it('renders a character’s skills grouped into cards and its skill queue', function (string $device) {
    $character = actingAsCharacter();
    $queuedSkill = seedCharacterSkills($character);

    $page = deviceVisit($device, '/character/skills');
    $page->assertNoSmoke();
    $page->waitForText('Character Skills');

    // Skills fetch on mount and group by their type.group.name into a card per group.
    $page->waitForText('Gunnery');
    $page->waitForText('Spaceship Command');
    $page->waitForText('Small Hybrid Turret');

    // The Skill Queue card lists the actively-training skill (future finish_date).
    $page->waitForText('Skill Queue');
    $page->waitForText($queuedSkill);

    snap($page, "character-skills-{$device}");
})->with(['desktop', 'iphone']);

it('renders a skills section for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    seedCharacterSkills($mainCharacter);
    seedCharacterSkills($secondCharacter);

    $page = deviceVisit($device, '/character/skills');
    $page->assertNoSmoke();
    $page->waitForText('Character Skills');

    // One SkillsComponent (character header + skills + queue) renders per owned character; both
    // characters' names appear in their EntityByIdBlock section headers.
    $page->waitForText($mainCharacter->name);
    $page->waitForText($secondCharacter->name);

    snap($page, "character-skills-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('shows an empty skill queue state when nothing is training', function (string $device) {
    $character = actingAsCharacter();

    // Trained skills but nothing in the queue → the Skill Queue card shows its empty state instead
    // of rendering nothing (the pre-refactor behaviour).
    $gunnery = makeSkillType(['type' => 3300, 'type_name' => 'Gunnery', 'group' => 255, 'group_name' => 'Gunnery']);
    Skill::factory()->create([
        'character_id' => $character->character_id,
        'skill_id' => $gunnery->type_id,
        'active_skill_level' => 5,
        'trained_skill_level' => 5,
        'skillpoints_in_skill' => 256_000,
    ]);

    $page = deviceVisit($device, '/character/skills');
    $page->assertNoSmoke();
    $page->waitForText('Character Skills');
    $page->waitForText('Skill Queue');
    $page->waitForText('No skills in training.');

    snap($page, "character-skills-empty-queue-{$device}");
})->with(['desktop', 'iphone']);

it('stacks the skill queue and the skills in one column on a phone', function () {
    seedCharacterSkills(actingAsCharacter());

    $page = deviceVisit('iphone', '/character/skills');
    $page->waitForText('Spaceship Command');

    snap($page, 'character-skills-columns-iphone');
    expect(gridColumnCount($page, "[...document.querySelectorAll('h3')].find((heading) => heading.textContent.trim() === 'Skill Queue')"))->toBe(1);
});

it('stacks the loading skeleton of the skills in one column on a phone', function () {
    seedCharacterSkills(actingAsCharacter());

    $page = deviceVisit('iphone', '/character/wallets');
    $page->waitForText('Journal');
    $page->waitForEvent('networkidle');

    // The skeleton only stays visible while the deferred props are held back.
    $page->script(<<<'JS'
        (() => {
            const { setRequestHeader, send } = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                this.isPartialReload ||= name.toLowerCase() === 'x-inertia-partial-data';
                return setRequestHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (! this.isPartialReload) send.call(this, body);
            };
            document.querySelector('a[href$="/character/skills"]').click();
        })()
        JS);
    $page->waitForText('Character Skills');

    $page->assertDontSee('Skill Queue');
    $page->screenshot(true, 'character-skills-skeleton-columns-iphone');
    expect(gridColumnCount($page, "document.querySelector('[data-test=skills-skeleton]')"))->toBe(1);
});

it('tells the active level of a skill from its trained level', function () {
    $character = actingAsCharacter();
    Skill::factory()->create([
        'character_id' => $character->character_id,
        'skill_id' => makeSkillType(['type' => 3300, 'type_name' => 'Gunnery', 'group' => 255, 'group_name' => 'Gunnery'])->type_id,
        'active_skill_level' => 3,
        'trained_skill_level' => 5,
        'skillpoints_in_skill' => 256_000,
    ]);
    $levels = "document.querySelector('main li [role=img]')";

    $page = visit('/character/skills');
    waitUntil($page, "!! {$levels}");

    $page->assertScript("{$levels}.getAttribute('aria-label')", 'Level 5 of 5, 3 active');
    // The outline icon has no fill.
    expect($page->script("[...{$levels}.querySelectorAll('svg')].map((star) => star.getAttribute('fill') !== 'none')"))
        ->toBe([true, true, true, false, false]);
});
