<?php

declare(strict_types=1);

namespace Core;

/**
 * Maps METHOD + path to a handler. Patterns may contain {name} placeholders that match one
 * path segment, e.g. /products/{slug}. Handlers receive (Request $request, array $params) and
 * return a Response.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '';
        $parts = preg_split('/(\{[a-zA-Z_][a-zA-Z0-9_]*\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $part) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $part, $m)) {
                $regex .= '(?P<' . $m[1] . '>[^/]+)';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }
        $this->routes[] = ['method' => strtoupper($method), 'regex' => '#^' . $regex . '$#', 'handler' => $handler];
    }

    /** Returns the handler's Response, a 405, or the 404 page. */
    public function dispatch(Request $request): Response
    {
        $path = $request->path === '/' ? '/' : rtrim($request->path, '/');
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $response = ($route['handler'])($request, $params);
            if (!$response instanceof Response) {
                throw new \LogicException('Route handler for ' . $path . ' did not return a Response');
            }
            return $response;
        }

        if ($allowed !== []) {
            return Response::text('Method not allowed', 405)->header('Allow', implode(', ', array_unique($allowed)));
        }
        return Response::notFound();
    }
}
