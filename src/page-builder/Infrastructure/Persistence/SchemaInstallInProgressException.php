<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\Persistence;

/**
 * Raised when another request is installing the Page Builder tables right now
 * and the version they will have is not stored yet.
 *
 * Nothing is wrong: the install takes a moment after an update. This request
 * goes on without Page Builder, and the next one finds the version stored. It
 * is a class of its own so the host can tell it from a failure and keep quiet
 * about it, where an install that could not be verified is shown to the
 * site's managers.
 */
final class SchemaInstallInProgressException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another request is installing the Page Builder database tables.');
    }
}
