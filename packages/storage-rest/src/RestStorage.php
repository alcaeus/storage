<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Metadata\Json\JsonFormat;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** The resources of one service */
final readonly class RestStorage
{
    private Transport $transport;

    private JsonFormat $format;

    /**
     * @param ClientInterface $client  Takes care of authentication and the like
     * @param string          $baseUri The URI that all paths are relative to
     */
    public function __construct(
        ClientInterface $client,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        string $baseUri,
        private Dialect $dialect = new DefaultDialect(),
    ) {
        $this->transport = new Transport($client, $requestFactory, $streamFactory, $baseUri);
        $this->format = new JsonFormat();
    }

    /** The format of all resources, to register codecs with */
    public function format(): JsonFormat
    {
        return $this->format;
    }

    public function resource(string $name): ResourceAdapter
    {
        return new ResourceAdapter($this->transport, $this->dialect, $name, $this->format);
    }

    public function readOnlyResource(string $name): ReadOnlyResourceAdapter
    {
        return new ReadOnlyResourceAdapter($this->transport, $this->dialect, $name, $this->format);
    }
}
