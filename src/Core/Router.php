<?php
declare(strict_types=1);

namespace Flow\Core;

/**
 * Egyszerű, gyors router. Útvonal minta: /blog/{slug}
 * A paraméterek alapból [a-z0-9-] karakterekre korlátozottak.
 */
final class Router
{
    /** @var array<string, list<array{regex:string, params:list<string>, handler:callable}>> */
    private array $routes = [];
    /** @var (callable(Request):Response)|null nem talált útvonalra (pl. a beállított 404-es oldal) */
    public $notFound = null;

    public function get(string $pattern, callable $handler): void  { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, callable $handler): void { $this->add('POST', $pattern, $handler); }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $params = [];
        $regex = preg_replace_callback('#\{([a-z_]+)(?::([^}]+))?\}#', function (array $m) use (&$params) {
            $params[] = $m[1];
            return '(' . ($m[2] ?? '[a-z0-9-]+') . ')';
        }, $pattern);
        $this->routes[$method][] = ['regex' => '#^' . $regex . '$#', 'params' => $params, 'handler' => $handler];
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $request->path, $m)) {
                $args = array_combine($route['params'], array_slice($m, 1)) ?: [];
                return ($route['handler'])($request, $args);
            }
        }
        foreach ($this->routes as $m => $routes) {
            if ($m === $method) continue;
            foreach ($routes as $route) {
                if (preg_match($route['regex'], $request->path)) {
                    return Response::html('Method Not Allowed', 405);
                }
            }
        }
        if ($this->notFound !== null && $method === 'GET') return ($this->notFound)($request);
        return Response::html('<h1>404 – Az oldal nem található</h1>', 404);
    }
}
