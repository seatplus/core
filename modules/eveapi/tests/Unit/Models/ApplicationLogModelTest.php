<?php

use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

it('has causer morph relationshio', function () {
    $application = Application::factory()->create();

    $log = $application->logEntries()->create([
        'causer_type' => CharacterInfo::class,
        'causer_id' => test()->test_character->character_id,
        'type' => fake()->randomElement(['decision', 'comment']),
        'comment' => fake()->text,
    ]);

    expect($log)->causer->toBeInstanceOf(CharacterInfo::class)
        ->and($log->application)->toBeInstanceOf(Application::class);
});
