<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Rest\Exception\RequestFailed;
use JsonException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function json_decode;
use function json_encode;
use function ltrim;
use function rtrim;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/**
 * Sends calls, and decodes the bodies of responses that are needed
 *
 * @internal
 */
final readonly class Transport
{
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private string $baseUri,
    ) {
    }

    /**
     * @return ResponseInterface|null The response, or null if the service answered with 404
     *
     * @throws RequestFailed
     */
    public function send(Call $call): ?ResponseInterface
    {
        $uri = rtrim($this->baseUri, '/') . '/' . ltrim($call->path, '/');
        $request = $this->requestFactory->createRequest($call->method, $uri)->withHeader('Accept', 'application/json');

        if ($call->body !== null) {
            $json = json_encode($call->body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        foreach ($call->headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = $this->client->sendRequest($request);
        $status = $response->getStatusCode();

        if ($status === 404) {
            return null;
        }

        if ($status < 200 || $status >= 300) {
            throw new RequestFailed($call, $response);
        }

        return $response;
    }

    /** @throws JsonException */
    public function decode(ResponseInterface $response): mixed
    {
        $body = (string) $response->getBody();

        return $body === '' ? null : json_decode($body, flags: JSON_THROW_ON_ERROR);
    }
}
