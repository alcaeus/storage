<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Closure;
use MongoDB\Client;
use MongoDB\Driver\Session;

use function MongoDB\with_transaction;

/**
 * A client and the session of its current transaction, which all its collections have to use
 *
 * @internal
 */
final class Connection
{
    public private(set) ?Session $session = null;

    public function __construct(public readonly Client $client)
    {
    }

    /** @param Closure(): void $operations */
    public function transactional(Closure $operations): void
    {
        // Operations within a running transaction join it
        if ($this->session?->isInTransaction() === true) {
            $operations();

            return;
        }

        $session = $this->client->startSession();
        $this->session = $session;

        try {
            with_transaction($session, static function () use ($operations): void {
                $operations();
            });
        } finally {
            $this->session = null;
            $session->endSession();
        }
    }
}
