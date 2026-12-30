<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    public function test_user_api_is_not_registered_or_served_by_a_fallback(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());
        $this->assertFalse($routes->contains(fn ($route) => $route->uri() === 'api/user'
            || in_array('auth:api', $route->middleware(), true)));

        foreach (['/api/user', '/api/user/', '/index.php/api/user'] as $path) {
            $this->getJson($path)->assertNotFound();
            $this->call('HEAD', $path)->assertNotFound();
        }
    }

    public function test_web_session_is_preserved_without_a_token_guard(): void
    {
        $this->assertSame('web', config('auth.defaults.guard'));
        $this->assertSame('session', config('auth.guards.web.driver'));
        $this->assertArrayNotHasKey('api', config('auth.guards'));
        $this->assertNotContains('token', array_column(config('auth.guards'), 'driver'));
    }
}
