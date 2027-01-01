<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Doctrine\DBAL\Connection;

/** The tables and views of one connection, which share its transactions */
final readonly class DbalStorage
{
    private SqlFormat $format;

    public function __construct(private Connection $connection)
    {
        $this->format = new SqlFormat($connection->getDatabasePlatform());
    }

    /** The format of all tables and views, to register codecs with */
    public function format(): SqlFormat
    {
        return $this->format;
    }

    public function table(string $name): TableAdapter
    {
        return new TableAdapter($this->connection, $name, $this->format);
    }

    /** A view is only read, and so is a table that is accessed like this */
    public function view(string $name): ViewAdapter
    {
        return new ViewAdapter($this->connection, $name, $this->format);
    }
}
