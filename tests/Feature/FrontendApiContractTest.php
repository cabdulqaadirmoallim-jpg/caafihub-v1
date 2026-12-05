<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Frontend -> API contract: every API call written in the page JavaScript must match a route the server has,
 * with the same HTTP method. Catches a renamed or removed endpoint before a page silently breaks.
 */
class FrontendApiContractTest extends TestCase
{
    private const UUID = '11111111-2222-4333-8444-555555555555';

    /** @return list<array{0:string,1:string}> [method, path] found in the JS */
    private function calls(): array
    {
        $src = file_get_contents(public_path('assets/js/components.js')) . file_get_contents(public_path('assets/js/core.js'));
        $calls = [];
        // api('METHOD', '/literal' + var + '/literal' ...)
        preg_match_all("/\\bapi\\(\\s*'(GET|POST|PUT|PATCH|DELETE)'\\s*,\\s*'(\\/[^']*)'((?:\\s*\\+\\s*(?:[A-Za-z_][\\w.\\[\\]]*|'[^']*'))*)/", $src, $m, PREG_SET_ORDER);
        // variables whose few possible values are known (each value must have its own route)
        $values = ['a.kind' => ['payment', 'settlement', 'refund']];
        foreach ($m as $c) {
            $paths = [$c[2]];
            preg_match_all("/\\+\\s*([A-Za-z_][\\w.\\[\\]]*|'[^']*')/", $c[3], $parts);
            foreach ($parts[1] as $p) {
                $next = [];
                foreach ($paths as $path) {
                    if ($p[0] === "'") {
                        $next[] = $path . trim($p, "'");
                    } elseif (!str_ends_with($path, '/')) {
                        $next[] = $path; // a query string or suffix after a full path, e.g. '/listings' + qs
                    } elseif (isset($values[$p])) {
                        foreach ($values[$p] as $v) {
                            $next[] = $path . $v;
                        }
                    } else {
                        $next[] = $path . (str_ends_with($path, '/factors/') ? self::UUID : '1');
                    }
                }
                $paths = $next;
            }
            foreach ($paths as $path) {
                $calls[] = [$c[1], strtok($path, '?')];
            }
        }
        // list pages built by pager('/path') and optional loads opt('/path'): GET
        preg_match_all("/\\b(?:pager|opt)\\(\\s*'(\\/[^']+)'/", $src, $m2);
        foreach ($m2[1] as $p) {
            $calls[] = ['GET', strtok($p, '?')];
        }
        // protected file downloads: fetchFile('/prescriptions/' + id + '/document') via openFile(...)
        preg_match_all("/openFile\\(\\s*'(\\/[^']*)'\\s*\\+\\s*[\\w.]+\\s*\\+\\s*'([^']*)'/", $src, $m3, PREG_SET_ORDER);
        foreach ($m3 as $c) {
            $calls[] = ['GET', $c[1] . '1' . $c[2]];
        }
        // raw fetch() calls with a fixed path (refresh, logout)
        preg_match_all("/fetch\\('(\\/[^']+)'\\s*,\\s*\\{\\s*method:\\s*'(\\w+)'/", $src, $m4, PREG_SET_ORDER);
        foreach ($m4 as $c) {
            $calls[] = [$c[2], $c[1]];
        }
        return array_values(array_unique($calls, SORT_REGULAR));
    }

    public function test_every_frontend_api_call_has_a_server_route(): void
    {
        $calls = $this->calls();
        $this->assertGreaterThan(40, count($calls), 'expected to find the frontend API calls');
        $missing = [];
        foreach ($calls as [$method, $path]) {
            try {
                $route = Route::getRoutes()->match(Request::create($path, $method));
                if (str_contains((string) $route->getActionName(), 'ViewController') || $route->getActionName() === 'Closure') {
                    $missing[] = "$method $path -> page, not API";
                }
            } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
                $missing[] = "$method $path";
            }
        }
        $this->assertSame([], $missing, 'frontend calls with no matching API route');
    }

    public function test_every_api_route_is_used_by_a_page_or_documented_as_api_only(): void
    {
        // Routes no page calls on purpose (used by scripts, tests or future screens). Keep this list short.
        $apiOnly = [];
        $used = [];
        foreach ($this->calls() as [$method, $path]) {
            try {
                $r = Route::getRoutes()->match(Request::create($path, $method));
                $used[$method . ' ' . $r->uri()] = true;
            } catch (\Throwable) {
            }
        }
        $unused = [];
        foreach (Route::getRoutes() as $r) {
            $action = (string) $r->getActionName();
            if (!str_starts_with($action, 'App\\Http\\Controllers\\') || str_contains($action, 'ViewController')) {
                continue;
            }
            foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                $key = $m . ' ' . $r->uri();
                if (!isset($used[$key]) && !in_array($key, $apiOnly, true)) {
                    $unused[] = $key;
                }
            }
        }
        sort($unused);
        $this->assertSame([], $unused, 'API routes no page calls (wire them up, or add them to $apiOnly with a reason)');
    }
}
