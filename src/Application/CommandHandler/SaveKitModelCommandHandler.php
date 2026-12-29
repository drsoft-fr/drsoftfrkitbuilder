<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\CommandHandler;

use DrSoftFr\Module\KitBuilder\Application\Command\SaveKitModelCommand;
use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Port\AttributeCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelBusyException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;

final class SaveKitModelCommandHandler
{
    public function __construct(
        private readonly KitModelRepositoryInterface $repository,
        private readonly ModelValidator $validator,
        private readonly MultistoreCheckerInterface $multistore,
        private readonly AttributeCheckerInterface $attributes
    ) {
    }

    /**
     * @throws MultistoreEnabledException
     * @throws InvalidModelException
     * @throws ModelChangedException
     * @throws ModelBusyException
     */
    public function __invoke(SaveKitModelCommand $command): KitModel
    {
        if ($this->multistore->isEnabled()) {
            throw MultistoreEnabledException::create();
        }

        $issues = array_merge($this->validator->validate($command->model), $this->checkAttributes($command->model));

        if (Issue::hasError($issues)) {
            throw new InvalidModelException($issues);
        }

        return $this->repository->save($command->model, $command->employeeId);
    }

    /**
     * Conditions, tables and mappings only use the values of the options: checking the options is enough.
     *
     * @return Issue[]
     */
    private function checkAttributes(KitModel $model): array
    {
        $issues = [];
        $existing = $this->attributes->attributeIds(
            array_map(static fn (Option $option): int => $option->attributeGroupId, $model->options)
        );

        foreach ($model->options as $option) {
            $context = ['option' => $option->attributeGroupId];

            if (!isset($existing[$option->attributeGroupId])) {
                $issues[] = Issue::error(IssueCode::MissingAttributeGroup, 'The attribute group does not exist in the shop', $context);

                continue;
            }

            foreach ($option->values as $value) {
                if (!in_array($value->attributeId, $existing[$option->attributeGroupId], true)) {
                    $issues[] = Issue::error(
                        IssueCode::MissingAttribute,
                        'The attribute does not exist in this group',
                        $context + ['attribute' => $value->attributeId]
                    );
                }
            }
        }

        return $issues;
    }
}
