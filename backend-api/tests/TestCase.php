<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test fixtures must never inherit live delivery settings from .env
        // or a cached configuration. HTTP integration tests install fakes.
        config(['services.smslenz.enabled' => false, 'communications.email_enabled' => false, 'mail.default'=>'array']);
        Mail::fake();
        Http::preventStrayRequests();
    }
}
