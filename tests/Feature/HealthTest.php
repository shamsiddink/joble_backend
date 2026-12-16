<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_is_up(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    /**
     * Корень — страница состояния (routes/web.php): ссылки на Swagger, API и админку и проверка подключений.
     * Открывается, даже когда база или кэш недоступны, — по ней и видно, что именно лежит.
     */
    public function test_root_shows_status_page_with_links(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('/api/documentation', false)
            ->assertSee('/admin', false)
            ->assertSee('PostgreSQL');
    }
}
