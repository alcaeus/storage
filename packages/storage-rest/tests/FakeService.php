<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Rest;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_slice;
use function array_values;
use function explode;
use function is_bool;
use function json_decode;
use function json_encode;
use function ltrim;
use function parse_str;
use function rawurldecode;
use function str_starts_with;
use function usort;

use const JSON_PRESERVE_ZERO_FRACTION;

/** A REST service following the default conventions, which keeps its records in memory */
final class FakeService implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var array<string, array<string, array<string, mixed>>> Records by resource and identifier */
    private array $records = [];

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        $path = explode('/', ltrim($request->getUri()->getPath(), '/'));
        $resource = $path[0];
        $identifier = isset($path[1]) ? rawurldecode($path[1]) : null;
        parse_str($request->getUri()->getQuery(), $query);
        $body = (array) json_decode((string) $request->getBody());

        if ($identifier !== null && ! isset($this->records[$resource][$identifier])) {
            return $this->respond(404);
        }

        switch ($request->getMethod()) {
            case 'GET':
                return $this->respond(200, $identifier !== null
                    ? (object) $this->records[$resource][$identifier]
                    : $this->query($resource, $query));

            case 'POST':
                if (isset($this->records[$resource][$body['id']])) {
                    return $this->respond(409);
                }

                $this->records[$resource][$body['id']] = $body;

                return $this->respond(201, (object) $body);

            case 'PATCH':
                $this->records[$resource][$identifier] = [...$this->records[$resource][$identifier], ...$body];

                return $this->respond(204);

            case 'DELETE':
                unset($this->records[$resource][$identifier]);

                return $this->respond(204);

            default:
                return $this->respond(405);
        }
    }

    /**
     * @param array<mixed> $query
     *
     * @return list<object>
     */
    private function query(string $resource, array $query): array
    {
        $order = isset($query['sort']) ? explode(',', $query['sort']) : [];
        $limit = isset($query['limit']) ? (int) $query['limit'] : null;
        $offset = (int) ($query['offset'] ?? 0);
        unset($query['sort'], $query['limit'], $query['offset']);

        $records = array_values(array_filter($this->records[$resource] ?? [], static function (array $record) use ($query): bool {
            foreach ($query as $field => $expected) {
                $value = $record[$field] ?? null;
                if (! array_key_exists($field, $record) || (is_bool($value) ? json_encode($value) : (string) $value) !== $expected) {
                    return false;
                }
            }

            return true;
        }));

        usort($records, static function (array $a, array $b) use ($order): int {
            foreach ($order as $field) {
                $descending = str_starts_with($field, '-');
                $field = ltrim($field, '-');
                $result = $a[$field] <=> $b[$field];
                if ($result !== 0) {
                    return $descending ? -$result : $result;
                }
            }

            return 0;
        });

        return array_map(static fn (array $record) => (object) $record, array_slice($records, $offset, $limit));
    }

    private function respond(int $status, mixed $body = null): ResponseInterface
    {
        $factory = new Psr17Factory();
        $response = $factory->createResponse($status);

        return $body === null
            ? $response
            : $response->withBody($factory->createStream((string) json_encode($body, JSON_PRESERVE_ZERO_FRACTION)));
    }
}
