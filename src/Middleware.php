<?php

declare(strict_types=1);

namespace ScraperCheck;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * For whatever speaks PSR-15 (Slim, Mezzio...). It goes after your sign-in and right before your pages.
 */
final class Middleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ScraperCheck $check,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $uri = $request->getUri();
        $server = $request->getServerParams();
        $answer = $this->check->check(new Request(
            $request->getMethod(),
            $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : ''),
            $uri->getScheme() === 'https',
            is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '',
            $request->getHeaders(),
            body: static function (int $most) use ($request): string {
                $body = $request->getBody();
                if ($body->isSeekable()) {
                    $body->rewind();
                }

                return $body->read($most);
            },
            native: $request,
        ));
        if ($answer === null) {
            return $handler->handle($request);
        }
        $response = $this->responses->createResponse($answer->status)->withBody($this->streams->createStream($answer->body));
        foreach ($answer->headers as [$name, $value]) {
            $response = $response->withAddedHeader($name, $value);
        }

        return $response;
    }
}
