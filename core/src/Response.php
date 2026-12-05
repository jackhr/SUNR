<?php

declare(strict_types=1);

namespace Core;

/** An HTTP response. Build one, then send() it. */
final class Response
{
    /** Security headers sent with every PHP response (public/.htaccess sends the same for static files). */
    public const SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; font-src 'self'; "
            . "img-src 'self' data:; media-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; "
            . "form-action 'self'; frame-ancestors 'self'",
    ];

    /** @var array<string, string> */
    private array $headers = [];

    public function __construct(private string $body = '', private int $status = 200)
    {
    }

    public static function html(string $body, int $status = 200): self
    {
        return (new self($body, $status))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public static function text(string $body, int $status = 200): self
    {
        return (new self($body, $status))->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /** @param array<mixed>|object $data */
    public static function json(array|object $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return (new self($body, $status))->header('Content-Type', 'application/json');
    }

    /** Redirect to a site-relative path ("/faq") or a full URL. 301 = permanent, 303 = after a form POST. */
    public static function redirect(string $location, int $status = 302): self
    {
        return (new self('', $status))->header('Location', $location);
    }

    /** The site's 404 page (rendered by the handler that App registers), or plain text. */
    public static function notFound(): self
    {
        return App::notFound();
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function send(bool $withBody = true): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach (self::SECURITY_HEADERS + $this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        if ($withBody) {
            echo $this->body;
        }
    }
}
