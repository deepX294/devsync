<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Any request without a matching fake fails the test, so the suite can
        // never contact the real GitHub.
        Http::preventStrayRequests();

        // Page tests do not need compiled CSS and JavaScript.
        $this->withoutVite();
    }
}
