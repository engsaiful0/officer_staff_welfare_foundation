<?php

namespace Tests\Feature;

use App\Http\Controllers\MemberController;
use App\Http\Controllers\settings\User as UserSettings;
use App\Http\Middleware\AuthorizeRoute;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RouteAccessTest extends TestCase
{
    private const PUBLIC_ROUTES = ['/', 'login', 'auth/login-basic', 'lang/{locale}'];

    public function test_guests_are_turned_away_from_every_other_route(): void
    {
        // APP_URL may contain a sub-folder, which test requests must not repeat
        url()->forceRootUrl('http://localhost');

        foreach (app('router')->getRoutes() as $route) {
            if (in_array($route->uri(), self::PUBLIC_ROUTES, true)) {
                continue;
            }
            try {
                $middleware = $route->gatherMiddleware();
            } catch (\ErrorException) {
                continue; // the route's controller file does not exist, so it cannot run
            }
            if (! in_array('web', $middleware, true)) {
                continue;
            }
            $method = $route->methods()[0];
            $uri = '/'.preg_replace('/\{\w+\??\}/', '1', $route->uri());

            $this->assertSame(401, $this->json($method, $uri)->getStatusCode(), "$method $uri");
            $this->assertGuest();
        }
    }

    public function test_access_follows_the_users_permissions(): void
    {
        $viewer = $this->user(['member-view']);

        $this->assertTrue($this->allowed($viewer, MemberController::class, 'index'));
        $this->assertFalse($this->allowed($viewer, MemberController::class, 'update'));
        $this->assertFalse($this->allowed($this->user([]), MemberController::class, 'index'));
    }

    public function test_only_super_admin_can_manage_users_and_unlisted_routes(): void
    {
        $everything = $this->user(null);
        $superAdmin = $this->user([], 1);

        foreach ([[UserSettings::class, 'update'], ['App\Http\Controllers\NotListed', 'index']] as [$class, $method]) {
            $this->assertFalse($this->allowed($everything, $class, $method));
            $this->assertTrue($this->allowed($superAdmin, $class, $method));
        }
    }

    /** @param list<string>|null $permissions null = holds every permission */
    private function user(?array $permissions, int $ruleId = 2): User
    {
        $user = new class extends User
        {
            public ?array $granted = [];

            public function hasPermissionTo($permission)
            {
                return $this->granted === null || in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;
        $user->rule_id = $ruleId;

        return $user;
    }

    private function allowed(User $user, string $controller, string $method): bool
    {
        $request = Request::create('/x');
        $request->setUserResolver(fn () => $user);
        $request->setRouteResolver(fn () => new Route('GET', 'x', ['uses' => "$controller@$method", 'controller' => "$controller@$method"]));

        try {
            return (new AuthorizeRoute)->handle($request, fn () => response('ok'))->getStatusCode() === 200;
        } catch (HttpException $e) {
            return $e->getStatusCode() !== 403;
        }
    }
}
