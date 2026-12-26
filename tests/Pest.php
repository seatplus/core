<?php

use Tests\TestCase;

uses(TestCase::class)->in('Browser', 'Feature');

// On iPhone the success toast covers the button that stops impersonation for 10 seconds.
pest()->browser()->timeout(15_000);
