<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

class RouteIntegrityTest extends TestCase
{
    public function test_every_registered_controller_action_exists_and_is_public(): void
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->getActionName() === 'Closure') {
                continue;
            }

            [$class, $method] = array_pad(explode('@', $route->getActionName()), 2, '__invoke');
            $label = implode('|', $route->methods()).' '.$route->uri();
            $this->assertTrue(class_exists($class), $label.': controller missing');
            $this->assertTrue(method_exists($class, $method), $label.': action missing');
            $this->assertTrue((new ReflectionMethod($class, $method))->isPublic(), $label);
        }
    }

    public function test_route_names_are_unique(): void
    {
        $names = [];

        foreach (Route::getRoutes() as $route) {
            if ($name = $route->getName()) {
                $this->assertArrayNotHasKey($name, $names, $name);
                $names[$name] = true;
            }
        }
    }

    public function test_sensitive_forms_have_rate_limiting(): void
    {
        foreach ([
            'admin.session.store' => 'louzir-login',
            'shop.customer.session.create' => 'louzir-login',
            'shop.api.customers.session.create' => 'louzir-login',
            'admin.forget_password.store' => 'louzir-mail',
            'admin.reset_password.store' => 'louzir-mail',
            'shop.customers.forgot_password.store' => 'louzir-mail',
            'shop.customers.reset_password.store' => 'louzir-mail',
            'shop.customers.register.store' => 'louzir-mail',
            'shop.customers.resend.verification_email' => 'louzir-mail',
            'shop.subscription.store' => 'louzir-mail',
            'shop.home.contact_us.send_mail' => 'louzir-mail',
            'admin.two_factor.verifyTwoFactorCode' => 'louzir-two-factor',
        ] as $name => $limiter) {
            $this->assertContains('throttle:'.$limiter, Route::getRoutes()->getByName($name)->middleware(), $name);
        }
    }

    public function test_admin_get_routes_do_not_expose_data_to_guests(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), config('app.admin_url').'/')
                || ! in_array('GET', $route->methods())
                || str_contains($route->uri(), '{')
                || in_array($route->getName(), ['admin.session.create', 'admin.forget_password.create'])) {
                continue;
            }

            $response = $this->get('/'.$route->uri());
            $this->assertContains($response->status(), [302, 401, 403], $route->uri());

            if ($response->status() === 302) {
                $response->assertRedirect(route('admin.session.create'));
            }
        }
    }

    public function test_disabling_two_factor_requires_a_post_request(): void
    {
        $this->assertSame(['POST'], Route::getRoutes()->getByName('admin.two_factor.disable')->methods());
    }
}
