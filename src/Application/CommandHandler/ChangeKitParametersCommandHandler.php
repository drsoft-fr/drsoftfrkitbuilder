<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\ChangeKitParametersCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InvalidKitParametersException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\DamagedKitException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\DamagedModelException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

final class ChangeKitParametersCommandHandler
{
    public function __construct(
        private readonly KitRepositoryInterface $kits,
        private readonly KitModelRepositoryInterface $models,
        private readonly MultistoreCheckerInterface $multistore
    ) {
    }

    /**
     * @return bool False when the kit already had these values: nothing was written
     *
     * @throws MultistoreEnabledException
     * @throws KitNotFoundException
     * @throws DamagedKitException
     * @throws KitChangedException
     * @throws ModelNotFoundException
     * @throws DamagedModelException
     * @throws InvalidKitParametersException
     * @throws KitBusyException
     */
    public function __invoke(ChangeKitParametersCommand $command): bool
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $kit = $this->kits->find($command->productId) ?? throw KitNotFoundException::forProduct($command->productId);

        // Detached, then attached to another model.
        if ($kit->modelId !== $command->modelId) {
            throw KitChangedException::forProduct($command->productId);
        }

        $model = $this->models->find($kit->modelId) ?? throw ModelNotFoundException::forModel($kit->modelId);

        $isOutdated = $kit->lockVersion !== $command->lockVersion;

        try {
            $parameters = $this->parameters($model, $command->parameters);
        } catch (InvalidKitParametersException $e) {
            // The model may have lost a parameter since: the values are not what is wrong.
            throw $isOutdated ? KitChangedException::forProduct($command->productId) : $e;
        }

        // The same values sent twice (double click, lost answer) succeed, whatever version was read.
        if (!$kit->changeParameters($parameters)) {
            return false;
        }

        if ($isOutdated) {
            throw KitChangedException::forProduct($command->productId);
        }

        $this->kits->save($kit);

        return true;
    }

    /**
     * @param array<string, string> $texts
     *
     * @return array<string, Rational>
     */
    private function parameters(KitModel $model, array $texts): array
    {
        $known = [];

        foreach ($model->parameters as $parameter) {
            $known[$parameter->code] = true;
        }

        $values = [];
        $invalid = [];

        foreach ($texts as $code => $text) {
            try {
                $value = Rational::fromString($text);
            } catch (NumberConstraintException|NumberOverflowException) {
                $value = null;
            }

            // Same limits as the value of the model.
            if (isset($known[$code]) && true === $value?->fitsDatabase()) {
                $values[$code] = $value;
            } else {
                $invalid[] = (string) $code;
            }
        }

        return [] === $invalid ? $values : throw new InvalidKitParametersException($invalid);
    }
}
