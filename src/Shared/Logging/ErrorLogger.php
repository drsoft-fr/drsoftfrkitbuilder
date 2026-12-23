<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Shared\Logging;

use Throwable;

/**
 * Formats error messages written to the PrestaShop log.
 */
final class ErrorLogger
{
    private const PATTERN = 'drsoftfrkitbuilder - %s - Throwable #%d - %s';

    public static function fromThrowable(string $method, int $line, Throwable $t): string
    {
        return sprintf(
            self::PATTERN,
            "{$method}:{$line}",
            $t->getCode(),
            sprintf('%s (%s:%d)', $t->getMessage(), basename($t->getFile()), $t->getLine())
        );
    }
}
