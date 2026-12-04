<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\TestCase;

/**
 * Production runs on `php artisan route:cache`. The compiled matcher takes the first
 * route registered for a method + URI, while the plain RouteCollection keeps the last
 * one, so a duplicate can work in tests and break only in production.
 */
class CompiledRoutesTest extends TestCase
{
    public function test_compiled_routes_resolve_every_route_to_itself(): void
    {
        $router = $this->app->make(Router::class);
        $plain = $router->getRoutes();
        $compiled = $plain->compile();
        $router->setCompiledRoutes($compiled);
        $cached = $router->getRoutes();

        $mismatches = [];
        foreach ($plain->getRoutes() as $route) {
            if (in_array($route->getDomain(), [null, ''], true) === false) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $request = Request::create('/'.ltrim($this->fillParameters($route), '/'), $method);
                $expected = $plain->match($request);
                $actual = $cached->match($request);

                if ($expected->getName() !== $actual->getName() || $expected->getActionName() !== $actual->getActionName()) {
                    $mismatches[] = sprintf('%s %s: %s instead of %s', $method, $route->uri(),
                        $actual->getName() ?? $actual->getActionName(), $expected->getName() ?? $expected->getActionName());
                }
            }
        }

        $this->assertSame([], $mismatches, 'Routes resolve differently once cached');
    }

    public function test_storing_a_result_is_not_swallowed_by_the_legacy_results_redirect(): void
    {
        $router = $this->app->make(Router::class);
        $router->setCompiledRoutes($router->getRoutes()->compile());

        $this->assertSame('results.store', $router->getRoutes()->match(Request::create('/results', 'POST'))->getName());
        $this->assertSame('public.results', $router->getRoutes()->match(Request::create('/results', 'GET'))->getName());
    }

    private function fillParameters(Route $route): string
    {
        return preg_replace_callback('/\{(\w+)\??\}/', function (array $m) use ($route) {
            $pattern = $route->wheres[$m[1]] ?? null;

            return match (true) {
                $pattern === null => 'x1',
                preg_match('/^'.$pattern.'$/', '1') === 1 => '1',
                preg_match('/^'.$pattern.'$/', '00000000-0000-0000-0000-000000000000') === 1 => '00000000-0000-0000-0000-000000000000',
                default => 'x1',
            };
        }, $route->uri());
    }
}
