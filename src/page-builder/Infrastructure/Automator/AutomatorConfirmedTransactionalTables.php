<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\Automator;

use UncannyPageBuilder\Domain\ArrayShape;
use UncannyPageBuilder\Infrastructure\Persistence\ConfirmedTransactionalTablesInterface;

/**
 * Keeps the confirmed engine answer in Automator's own options table.
 *
 * The option is autoloaded. Automator reads all of its autoloaded options with
 * one query on every request, so reading this answer adds no query.
 */
final class AutomatorConfirmedTransactionalTables implements ConfirmedTransactionalTablesInterface
{
    public const OPTION_NAME = 'automator_page_builder_transactional_tables';

    /**
     * Check that Automator's option functions are loaded in this runtime.
     */
    public static function isAvailable(): bool
    {
        return function_exists('automator_get_option')
            && function_exists('automator_update_option')
            && function_exists('automator_delete_option');
    }

    public function tables(): ?array
    {
        $stored = automator_get_option(self::OPTION_NAME, null);
        if (!is_array($stored) || !ArrayShape::isList($stored)) {
            return null;
        }

        foreach ($stored as $table) {
            if (!is_string($table) || $table === '') {
                return null;
            }
        }

        return $stored;
    }

    public function confirm(array $tables): void
    {
        automator_update_option(self::OPTION_NAME, array_values($tables), true);
    }

    public function forget(): void
    {
        automator_delete_option(self::OPTION_NAME);
    }
}
