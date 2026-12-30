<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Service;

use DrSoftFr\Module\KitBuilder\Application\Port\AttributeCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\ProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Service\ModelValidator;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\Issue;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Option;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\Resolver\ComponentTarget;

/**
 * Everything that is checked before a model is saved: its rules, then what it uses in the shop.
 * The editor asks for the same checks while the model is edited.
 */
final class ModelChecker
{
    public function __construct(
        private readonly ModelValidator $validator,
        private readonly AttributeCheckerInterface $attributes,
        private readonly ProductCheckerInterface $products
    ) {
    }

    /**
     * @return Issue[]
     */
    public function check(KitModel $model): array
    {
        return array_merge($this->validator->validate($model), $this->checkAttributes($model), $this->checkProducts($model));
    }

    /**
     * Conditions and tables only use the values of the options: checking the options is enough. The
     * mappings of the active lines also use attributes of the components.
     *
     * @return Issue[]
     */
    private function checkAttributes(KitModel $model): array
    {
        $issues = [];
        $groupIds = array_map(static fn (Option $option): int => $option->attributeGroupId, $model->options);

        foreach ($model->activeLines() as $line) {
            foreach ($line->mapping as $rule) {
                $groupIds[] = $rule->componentGroupId();
            }
        }

        $existing = $this->attributes->attributeIds(array_values(array_unique($groupIds)));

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

        foreach ($model->activeLines() as $line) {
            foreach ($line->mapping as $rule) {
                $groupId = $rule->componentGroupId();

                foreach (array_diff($rule->componentAttributeIds(), $existing[$groupId] ?? []) as $attributeId) {
                    $issues[] = Issue::error(
                        IssueCode::ComponentAttributeNotFound,
                        'The component attribute does not exist in this group',
                        ['line' => $line->code, 'component_group' => $groupId, 'attribute' => $attributeId]
                    );
                }
            }
        }

        return $issues;
    }

    /**
     * Active lines only: a disabled line can be saved unfinished, and is not used by any kit.
     *
     * @return Issue[]
     */
    private function checkProducts(KitModel $model): array
    {
        $targets = [];

        foreach ($model->activeLines() as $line) {
            foreach ($line->resolver->targets() as $target) {
                // A table often gives the same product several times: one problem is enough.
                $targets[] = [$line->code, $target];
            }
        }

        $states = $this->products->states(array_values(array_unique(array_map(
            static fn (array $item): int => $item[1]->productId,
            $targets
        ))));
        $issues = [];

        foreach ($targets as [$lineCode, $target]) {
            $issue = $this->productIssue($lineCode, $target, $states[$target->productId] ?? null);

            if (null !== $issue) {
                $issues[implode(' ', [$issue->code, ...array_values($issue->context)])] = $issue;
            }
        }

        return array_values($issues);
    }

    /**
     * @param array{active: bool, combinationIds: int[]}|null $state
     */
    private function productIssue(string $lineCode, ComponentTarget $target, ?array $state): ?Issue
    {
        $context = ['line' => $lineCode, 'product' => $target->productId];

        return match (true) {
            null === $state => Issue::error(IssueCode::ComponentNotFound, 'The component product does not exist', $context),
            null !== $target->combinationId && !in_array($target->combinationId, $state['combinationIds'], true) => Issue::error(
                IssueCode::ComponentCombinationNotFound,
                'The component combination does not exist',
                $context + ['combination' => $target->combinationId]
            ),
            // The rules can be saved: the preview of the kits, then the publication, will refuse it.
            !$state['active'] => Issue::warning(IssueCode::ComponentDisabled, 'The component product is disabled', $context),
            default => null,
        };
    }
}
