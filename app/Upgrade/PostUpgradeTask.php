<?php

namespace App\Upgrade;

interface PostUpgradeTask
{
    // Must be idempotent and may only dispatch jobs the previous release can run, because its Horizon still works on the queue.
    public function run(): void;
}
