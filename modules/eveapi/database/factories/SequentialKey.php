<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Database\Factories;

trait SequentialKey
{
    // PHP keeps one counter per factory class, and it survives the test that fake()->unique() forgets after.
    private static int $drawnKeys = 0;

    // Each factory needs its own base, otherwise unrelated rows of two tables get the same id by chance.
    private static function nextKey(int $base): int
    {
        return $base + self::$drawnKeys++;
    }
}
