<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicDebugRoutesTest extends TestCase
{
    public function test_notification_debug_route_is_not_registered(): void
    {
        $this->getJson('/api/admin/notifications/debug/info')
            ->assertNotFound();
    }

    public function test_meta_test_routes_require_authentication(): void
    {
        $this->getJson('/api/meta-test/config')
            ->assertUnauthorized();

        $this->postJson('/api/meta-test/send-capi')
            ->assertUnauthorized();
    }
}
