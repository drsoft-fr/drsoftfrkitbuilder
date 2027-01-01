<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Controller;

use Context;
use DrSoftFr\Module\KitBuilder\Application\Exception\ApplicationException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\DomainException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelInUseException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Shared\Logging\ErrorLogger;
use drsoftfrkitbuilder;
use PrestaShopLogger;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shared by the controllers that act on a kit model.
 */
trait ModelActionTrait
{
    private readonly TranslatorInterface $translator;

    private function errorMessage(DomainException|ApplicationException $e): string
    {
        if ($e instanceof DamagedModelException) {
            PrestaShopLogger::addLog(ErrorLogger::fromThrowable(__METHOD__, __LINE__, $e), 3);
        }

        return $this->translate(match (true) {
            $e instanceof ModelInUseException => 'Kits use this model: it cannot be deleted.',
            $e instanceof ModelChangedException => 'This kit model was changed or deleted since you opened it. Nothing was saved: reload the page.',
            $e instanceof ModelNotFoundException => 'This kit model no longer exists.',
            $e instanceof ModelBusyException => 'Another save was running. Nothing was changed: try again.',
            $e instanceof MultistoreEnabledException => 'This module does not support multistore: nothing was changed.',
            $e instanceof InvalidModelException => 'This kit model has errors: correct it before you duplicate it.',
            $e instanceof DamagedModelException => 'The stored data of this kit model is damaged. The details are in the PrestaShop logs.',
            default => 'The operation failed: nothing was changed.',
        });
    }

    /**
     * What the editor needs to know about the page: its permission and its addresses.
     *
     * @param int|null $id Null for a new model
     *
     * @return array{readOnly: bool, urls: array<string, string>}
     */
    private function editorAccess(?int $id): array
    {
        $route = 'admin_drsoft_fr_kit_builder_model_';

        return [
            'readOnly' => !$this->isGranted(null === $id ? 'create' : 'update', ModelController::TAB_CLASS_NAME),
            'urls' => [
                'index' => $this->generateUrl($route . 'index'),
                'page' => null === $id ? $this->generateUrl($route . 'new') : $this->generateUrl($route . 'edit', ['id' => $id]),
                'save' => null === $id ? $this->generateUrl($route . 'create') : $this->generateUrl($route . 'save', ['id' => $id]),
                'check' => $this->generateUrl($route . 'check'),
                'products' => $this->generateUrl($route . 'products'),
            ],
        ];
    }

    /**
     * 32 hexadecimal digits, made once for a page: the same creation sent twice makes one model.
     */
    private function isCreationKey(string $key): bool
    {
        return 1 === preg_match('/^[0-9a-f]{32}$/D', $key);
    }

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
