<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

final class Price
{
    public function __construct(private readonly int $amount)
    {
    }

    public function amount(): int
    {
        return $this->amount;
    }
}
