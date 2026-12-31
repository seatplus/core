<?php

use Seatplus\Eveapi\Models\Mail\Mail;

it('never generates the id 0, which the mail page reads as no mail', function () {
    $ids = Mail::factory()->count(1000)->make(['from' => 1])->pluck('id');

    expect($ids)->each->toBeGreaterThan(0);
});
