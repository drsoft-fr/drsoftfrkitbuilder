<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Exception\Formula;

use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\FormulaError;

/**
 * Refused formula, with the place of the error for the editor.
 */
final class FormulaException extends DomainException
{
    /**
     * @param int|null $position Offset of the faulty character, from 0; null when it has no single place
     * @param array<string, string|int> $context Values quoted in the message
     */
    public function __construct(
        public readonly FormulaError $error,
        string $message,
        public readonly ?int $position = null,
        public readonly array $context = []
    ) {
        parent::__construct(
            null === $position ? $message : sprintf('%s (character %d)', $message, $position + 1)
        );
    }

    public static function unknownParameter(string $code, int $position): self
    {
        return new self(
            FormulaError::UnknownParameter,
            sprintf('Unknown parameter "%s"', $code),
            $position,
            ['parameter' => $code]
        );
    }

    public static function unknownLine(string $code, int $position): self
    {
        return new self(
            FormulaError::UnknownLine,
            sprintf('Unknown line "%s"', $code),
            $position,
            ['referenced_line' => $code]
        );
    }
}
