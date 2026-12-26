<?php

namespace App\Support;

use InvalidArgumentException;

class TrustedProxies
{
    /** @return list<string>|string */
    public static function parse(?string $value): array|string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return [];
        }

        if ($value === '*') {
            return '*';
        }

        $proxies = array_map(trim(...), explode(',', $value));

        foreach ($proxies as $proxy) {
            if (! self::isValid($proxy)) {
                throw new InvalidArgumentException("TRUSTED_PROXIES contains \"{$proxy}\". Use IP addresses and subnets separated by commas, \"private_ranges\", or a single \"*\" to trust every proxy.");
            }
        }

        return $proxies;
    }

    private static function isValid(string $proxy): bool
    {
        if ($proxy === 'private_ranges') {
            return true;
        }

        [$address, $prefix] = [...explode('/', $proxy, 2), null];

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($prefix === null) {
            return true;
        }

        $maximum = str_contains($address, ':') ? 128 : 32;

        // A prefix of 0 would trust everyone, which only "*" may do.
        return ctype_digit($prefix) && (int) $prefix >= 1 && (int) $prefix <= $maximum;
    }
}
