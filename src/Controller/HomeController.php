<?php

declare(strict_types=1);

namespace App\Controller;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class HomeController implements RequestHandlerInterface
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        private bool $contactManagementEnabled = false,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->streams->createStreamFromFile(__DIR__ . '/../View/contacts.html', 'r');
        if ($this->contactManagementEnabled) {
            $body = $this->streams->createStream(str_replace(
                'data-contact-management-enabled="false"',
                'data-contact-management-enabled="true"',
                $body->getContents(),
            ));
        }

        return $this->responses->createResponse(200)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withBody($body);
    }
}
