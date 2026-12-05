<?php

declare(strict_types=1);

namespace Core;

/** The current HTTP request, read once from PHP's globals. */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $server,
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $_GET,
            $_POST,
            $_FILES,
            $_SERVER,
        );
    }

    /** A query-string value as a string ('' when missing or not a string). */
    public function query(string $key): string
    {
        $value = $this->query[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    /** A posted value as a trimmed string ('' when missing or not a string). */
    public function input(string $key): string
    {
        $value = $this->post[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    /** A posted array of strings (for checkbox groups and the like). @return list<string> */
    public function inputList(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter($value, 'is_string'));
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function host(): string
    {
        return strtolower((string) ($this->server['HTTP_HOST'] ?? ''));
    }

    public function isHttps(): bool
    {
        $https = (string) ($this->server['HTTPS'] ?? '');
        return ($https !== '' && $https !== 'off') || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    /** Path plus query string, exactly as requested. */
    public function uri(): string
    {
        return (string) ($this->server['REQUEST_URI'] ?? '/');
    }
}
