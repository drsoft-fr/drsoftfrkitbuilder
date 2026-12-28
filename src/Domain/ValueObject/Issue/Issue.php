<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;

/**
 * One problem shown to the administrator.
 */
final class Issue
{
    /**
     * @param string $code Value of an IssueCode or of a FormulaError
     * @param string $message English text, for logs and as a fallback
     * @param array<string, string|int> $context Where the problem is: line, option, attribute…
     */
    private function __construct(
        public readonly Severity $severity,
        public readonly string $code,
        public readonly string $message,
        public readonly array $context
    ) {
    }

    /**
     * @param array<string, string|int> $context
     */
    public static function error(IssueCode $code, string $message, array $context = []): self
    {
        return new self(Severity::Error, $code->value, $message, $context);
    }

    /**
     * @param array<string, string|int> $context
     */
    public static function warning(IssueCode $code, string $message, array $context = []): self
    {
        return new self(Severity::Warning, $code->value, $message, $context);
    }

    public static function fromFormula(FormulaException $exception, string $lineCode): self
    {
        $context = ['line' => $lineCode] + $exception->context;

        if (null !== $exception->position) {
            $context['position'] = $exception->position;
        }

        return new self(Severity::Error, $exception->error->value, $exception->getMessage(), $context);
    }

    public function isError(): bool
    {
        return Severity::Error === $this->severity;
    }

    /**
     * @param self[] $issues
     */
    public static function hasError(array $issues): bool
    {
        foreach ($issues as $issue) {
            if ($issue->isError()) {
                return true;
            }
        }

        return false;
    }
}
