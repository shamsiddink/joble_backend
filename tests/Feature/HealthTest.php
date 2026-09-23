<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_is_up(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_root_redirects_to_swagger_ui(): void
    {
        $this->get('/')->assertRedirect('/api/documentation');
    }
}
