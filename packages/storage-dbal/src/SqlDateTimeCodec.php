<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

use function is_string;
use function preg_match;

/** Stores dates as the platform formats them, in UTC. The UTC offset is lost */
final readonly class SqlDateTimeCodec implements Codec
{
    /** What databases return, which may have a fraction or an offset that the format of the platform does not */
    private const string PATTERN = '/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d(?:\.\d{1,6})?(?: ?(?:Z|[+-]\d\d(?::?\d\d)?))?$/D';

    /** @param class-string<DateTime|DateTimeImmutable> $dateTimeClass */
    public function __construct(private string $dateTimeClass, private string $format)
    {
    }

    /** @phpstan-assert-if-true string $value */
    public function canDecode(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /** @phpstan-assert-if-true DateTimeInterface $value */
    public function canEncode(mixed $value): bool
    {
        return $value instanceof DateTimeInterface;
    }

    public function decode(mixed $value): DateTime|DateTimeImmutable
    {
        if (! $this->canDecode($value)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        $utc = new DateTimeZone('UTC');

        // The timezone only applies to values without an offset
        return $this->dateTimeClass::createFromInterface(new DateTimeImmutable($value, $utc)->setTimezone($utc));
    }

    public function encode(mixed $value): string
    {
        if (! $this->canEncode($value)) {
            throw UnsupportedValue::invalidEncodableValue($value);
        }

        return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format($this->format);
    }
}
