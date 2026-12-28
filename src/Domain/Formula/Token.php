<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

final class Token
{
    public function __construct(
        public readonly TokenType $type,
        public readonly string $text,
        public readonly int $position
    ) {
    }

    public function isOperator(string ...$operators): bool
    {
        return TokenType::Operator === $this->type && in_array($this->text, $operators, true);
    }
}
