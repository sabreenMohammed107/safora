<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Guards the authorization structure of every route, so a new route cannot silently ship unprotected:
 * admin screens need an active signed-in admin, portal screens a signed-in client with portal access,
 * library and PRP screens their permission; plus throttled public endpoints and security headers.
 */
class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Routes reachable without signing in.
     *
     * @var list<string>
     */
    private const array PUBLIC_ROUTES = [
        'admin.login', 'admin.login.store', 'portal.login', 'portal.login.store',
        'portal.register', 'portal.register.store', 'locale.update', 'agent.login', 'agent.login.store',
    ];

    /**
     * Admin routes allowed without a `can:` middleware: the signed-in admin's own screens, and staff /
     * roles whose controllers authorize through policies (Gate::authorize).
     *
     * @var list<string>
     */
    private const array ADMIN_POLICY_ROUTES = ['admin.dashboard', 'admin.logout', 'admin.profile.', 'admin.notifications.', 'admin.mailbox.', 'admin.staff.', 'admin.roles.'];

    /**
     * @return list<Route>
     */
    private function appRoutes(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route): bool => Str::startsWith($route->uri(), ['admin', 'portal', 'agent']) && $route->getName() !== null,
        ));
    }

    public function test_every_admin_route_requires_an_active_admin_and_a_permission(): void
    {
        foreach ($this->appRoutes() as $route) {
            $name = $route->getName();

            if (! Str::startsWith($name, 'admin.') || in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth:admin', $middleware, "{$name} must require an admin.");
            $this->assertContains('admin.active', $middleware, "{$name} must require an active admin.");

            $hasPermission = collect($middleware)->contains(fn (string $item): bool => str_starts_with($item, 'can:'));
            $usesPolicy = Str::startsWith($name, self::ADMIN_POLICY_ROUTES);
            $this->assertTrue($hasPermission || $usesPolicy, "{$name} needs a can: permission middleware.");

            if (str_starts_with($name, 'admin.haccp.')) {
                $this->assertContains('can:haccp.manage', $middleware, "{$name} must require haccp.manage.");
            }
        }
    }

    public function test_every_portal_route_requires_a_client_with_portal_access(): void
    {
        foreach ($this->appRoutes() as $route) {
            $name = $route->getName();

            if (! Str::startsWith($name, 'portal.') || in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth:client', $middleware, "{$name} must require a client.");

            // Only sign-out, the "blocked" screen and the payment screen work while the company cannot use the portal.
            if (! in_array($name, ['portal.logout', 'portal.blocked', 'portal.payment', 'portal.payment.confirm'], true)) {
                $this->assertContains('portal.access', $middleware, "{$name} must require portal access.");
            }

            if (str_starts_with($name, 'portal.prp.')) {
                $this->assertContains('can:prp.access', $middleware, "{$name} must require prp.access.");
            }

            // Employees & certificates: read with employees.view, every change with employees.manage.
            if (str_starts_with($name, 'portal.employees.')) {
                $this->assertContains('can:employees.view', $middleware, "{$name} must require employees.view.");

                if (! in_array('GET', $route->methods(), true)) {
                    $this->assertContains('can:employees.manage', $middleware, "{$name} must require employees.manage.");
                }
            }

            if (str_starts_with($name, 'portal.haccp.')) {
                $this->assertContains('can:haccp.module,module', $middleware, "{$name} must require the module's permission.");
            }

            // Product HACCP plans and the screens drawn from them: readable with HACCP in the plan,
            // changeable (a branch's copy) only with haccp_plans.manage.
            if (Str::startsWith($name, ['portal.product-plans.', 'portal.plan-hazards.', 'portal.plan-limits.', 'portal.plan-controls.'])) {
                $this->assertContains('can:haccp.plans.view', $middleware, "{$name} must require HACCP in the plan.");

                if (! in_array('GET', $route->methods(), true)) {
                    $this->assertContains('can:haccp_plans.manage', $middleware, "{$name} must require haccp_plans.manage.");
                }
            }

            if (str_starts_with($name, 'portal.haccp.records.') || str_ends_with($name, 'link')) {
                $this->assertTrue(collect($middleware)->contains(fn (string $item): bool => in_array($item, ['can:records.create', 'can:records.edit', 'can:records.delete', 'can:products.manage'], true)), "{$name} needs a write permission.");
            }
        }
    }

    public function test_every_agent_route_requires_an_active_agent_and_only_their_own_clients(): void
    {
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            $name = $route->getName();

            if (! Str::startsWith($name, 'agent.') || in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth:agent', $middleware, "{$name} must require an agent.");
            $this->assertContains('agent.active', $middleware, "{$name} must require an active agent.");

            if (in_array('client', $route->parameterNames(), true)) {
                $this->assertContains('agent.client', $middleware, "{$name} must only open the agent's own clients.");
            }

            $checked++;
        }

        $this->assertGreaterThan(10, $checked);
    }

    public function test_sign_in_and_registration_are_rate_limited(): void
    {
        $this->assertContains('throttle:5,10', RouteFacade::getRoutes()->getByName('portal.register.store')->gatherMiddleware());
        $this->freezeTime();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('portal.login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
        }

        $this->post(route('portal.login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 60])]);
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get(route('portal.login'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
