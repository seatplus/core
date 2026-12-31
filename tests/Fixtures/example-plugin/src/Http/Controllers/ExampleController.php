<?php

namespace Acme\ExamplePlugin\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class ExampleController
{
    public function __invoke(): Response
    {
        return Inertia::render('acme/example-plugin::Example/Index', ['greeting' => __('Hello from the plugin')]);
    }
}
