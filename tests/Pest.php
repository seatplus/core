<?php

use Tests\TestCase;
use Tests\TestEnvironment;

TestEnvironment::load();

require_once __DIR__.'/../modules/eveapi/tests/Pest.php';
require_once __DIR__.'/../modules/auth/tests/Pest.php';
require_once __DIR__.'/../modules/web/tests/Pest.php';

uses(TestCase::class)->in('Browser', 'Feature', 'Plugin');
