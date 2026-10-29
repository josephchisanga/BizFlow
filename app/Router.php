<?php
/**
 * Minimal HTTP router.
 * Supports static and parameterised routes ("/transactions/{id}"). Route params
 * are passed to the handler as an associative array.
 */

declare(strict_types=1);

namespace App;

final class Router
{
    /** @var array<int, array{method:string,pattern:string,regex:string,vars:string[],handler:callable}> */
    private array $routes = [];

    /** @var callable|null */
    private $notFound = null;

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function setNotFound(callable $handler): void
    {
        $this->notFound = $handler;
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $vars = [];
        // Convert "/transactions/{id}" to a regex, capturing {id} as a named group.
        $regex = preg_replace_callback('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', function ($m) use (&$vars) {
            $vars[] = $m[1];
            return '([^/]+)';
        }, $pattern);
        $regex = '#^' . rtrim($regex, '/') . '/?$#';

        $this->routes[] = compact('method', 'pattern', 'regex', 'vars', 'handler');
    }

    /** Dispatch the current request. */
    public function dispatch(string $method, string $uri): void
    {
        // Strip query string and the app base path.
        $path = parse_url($uri, PHP_URL_PATH) ?? '/';
        if (BASE_PATH !== '' && str_starts_with($path, BASE_PATH)) {
            $path = substr($path, strlen(BASE_PATH));
        }
        $path = '/' . trim($path, '/');

        // Support HTML forms doing method spoofing via a hidden _method field.
        if ($method === 'POST' && isset($_POST['_method'])) {
            $spoof = strtoupper((string) $_POST['_method']);
            if (in_array($spoof, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $spoof;
            }
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $matches)) {
                array_shift($matches);
                $params = [];
                foreach ($route['vars'] as $i => $name) {
                    $params[$name] = $matches[$i] ?? null;
                }
                ($route['handler'])($params);
                return;
            }
        }

        if ($this->notFound) {
            ($this->notFound)();
            return;
        }
        http_response_code(404);
        echo 'Not found';
    }
}
