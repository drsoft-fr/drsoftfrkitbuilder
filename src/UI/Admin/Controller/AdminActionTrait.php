<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use drsoftfrkitbuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Texts, language and employee, for the controllers that act on something.
 */
trait AdminActionTrait
{
    private readonly TranslatorInterface $translator;

    private function languageId(): int
    {
        return (int) Context::getContext()->language->id;
    }

    private function employeeId(): ?int
    {
        $id = (int) (Context::getContext()->employee->id ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function translate(string $message, array $parameters = []): string
    {
        return $this->translator->trans($message, $parameters, drsoftfrkitbuilder::TRANSLATION_DOMAIN);
    }
}
