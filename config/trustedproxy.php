<?php

use App\Support\TrustedProxies;

return [

    // Read by Laravel's TrustProxies middleware; without a value no proxy is trusted.
    'proxies' => TrustedProxies::parse(env('TRUSTED_PROXIES')),

];
