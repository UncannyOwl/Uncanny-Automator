<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\Persistence;

/**
 * Remembers which WordPress tables were confirmed to use a transactional engine.
 *
 * SchemaManager reads this answer when Page Builder boots, so a request that
 * writes nothing does not ask the database for the engines again. Every
 * transaction still reads the engines of its own tables before it starts, and
 * deletes this answer when one of them is not transactional.
 */
interface ConfirmedTransactionalTablesInterface
{
    /**
     * Get the table names stored by confirm(), in the order they were given.
     *
     * @return string[]|null Null when nothing usable is stored.
     */
    public function tables(): ?array;

    /**
     * Store the table names that were just read as transactional.
     *
     * @param string[] $tables
     */
    public function confirm(array $tables): void;

    /**
     * Delete the stored answer so the next boot reads the engines again.
     */
    public function forget(): void;
}
