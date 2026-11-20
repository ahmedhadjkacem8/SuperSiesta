<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_homepage_contains_the_facebook_domain_verification_tag(): void
    {
        Cache::shouldReceive('remember')->once()->andReturn(null);

        $this->get('/')
            ->assertOk()
            ->assertSee(
                '<meta name="facebook-domain-verification" content="jfk6m2ea23p1idt9zny0pqmps6a5wg" />',
                false
            );
    }
}
