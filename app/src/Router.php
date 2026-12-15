<?php
declare(strict_types=1);

namespace Jsr;

/** Minimal router: '/{lang}/paper/{ref}' style patterns, one handler per method + pattern. */
final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add(['GET', 'HEAD'], $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add(['POST'], $pattern, $handler);
    }

    public function add(array $methods, string $pattern, callable $handler): void
    {
        $regex = preg_replace_callback(
            '#\{(\w+)\}#',
            static fn ($m) => $m[1] === 'lang' ? '(?P<lang>ar|en)' : '(?P<' . $m[1] . '>[^/]+)',
            $pattern
        );
        $this->routes[] = [$methods, '#^' . $regex . '$#u', $handler];
    }

    /**
     * @return array{0:int,1:?callable,2:array} [status, handler, params]; status 200, 404 or 405
     */
    public function match(string $method, string $path): array
    {
        $allowedElsewhere = false;
        foreach ($this->routes as [$methods, $regex, $handler]) {
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            if (!in_array($method, $methods, true)) {
                $allowedElsewhere = true;
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return [200, $handler, array_map('rawurldecode', $params)];
        }
        return [$allowedElsewhere ? 405 : 404, null, []];
    }
}
