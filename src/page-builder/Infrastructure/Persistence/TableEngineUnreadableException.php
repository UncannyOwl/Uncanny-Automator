<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\Persistence;

/**
 * Raised when the database did not answer the question "which storage engine
 * does this table use?".
 *
 * This is different from SourceTransactionsUnavailableException, which says a
 * table uses an engine other than InnoDB. A query that failed is no evidence
 * about the engine. Page Builder still refuses to run, because it could not
 * confirm what it needs, but nobody is told to convert a table.
 */
final class TableEngineUnreadableException extends \RuntimeException
{
    public function __construct(private readonly string $table)
    {
        parent::__construct(
            "Page Builder could not read the storage engine of table {$table}; the database did not answer the query.",
        );
    }

    public function table(): string
    {
        return $this->table;
    }
}
