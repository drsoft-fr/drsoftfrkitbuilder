<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Reference of a kit combination, e.g. "{product.reference}-{option:3}-{param:LENGTH}"
 * (specification §5.9). Options are named by attribute group ID: names change and are translated.
 */
final class ReferencePattern
{
    /**
     * Size of the reference column of PrestaShop combinations.
     */
    public const MAX_LENGTH = 64;

    private const TOKEN = '/\{([^{}]*)\}/';

    public function __construct(public readonly string $pattern)
    {
    }

    /**
     * An empty pattern leaves the references of the combinations as they are.
     */
    public function isEmpty(): bool
    {
        return '' === $this->pattern;
    }

    /**
     * Characters outside the tokens that PrestaShop refuses in a reference (Validate::isReference()).
     */
    public function hasForbiddenCharacter(): bool
    {
        return 1 !== preg_match('/^[^<>;={}]*$/Du', (string) preg_replace(self::TOKEN, '', $this->pattern));
    }

    /**
     * @param int[] $optionGroupIds
     * @param string[] $parameterCodes
     *
     * @return string[] Tokens the model cannot fill in, without braces
     */
    public function unknownTokens(array $optionGroupIds, array $parameterCodes): array
    {
        $known = ['product.reference'];

        foreach ($optionGroupIds as $groupId) {
            $known[] = 'option:' . $groupId;
        }

        foreach ($parameterCodes as $code) {
            $known[] = 'param:' . $code;
        }

        preg_match_all(self::TOKEN, $this->pattern, $matches);

        return array_values(array_unique(array_diff($matches[1], $known)));
    }

    /**
     * Same pattern, for options that have other IDs.
     *
     * @param callable(int): int $newId
     */
    public function withOptionIds(callable $newId): self
    {
        return new self((string) preg_replace_callback(
            '/\{option:(\d+)\}/',
            static fn (array $token): string => '{option:' . $newId((int) $token[1]) . '}',
            $this->pattern
        ));
    }

    /**
     * @param array<int, string> $optionCodes Attribute group ID => short code of the value
     * @param array<string, Rational> $parameters
     */
    public function render(string $productReference, array $optionCodes, array $parameters): string
    {
        $values = ['{product.reference}' => $productReference];

        foreach ($optionCodes as $groupId => $code) {
            $values['{option:' . $groupId . '}'] = $code;
        }

        foreach ($parameters as $code => $value) {
            $values['{param:' . $code . '}'] = $value->toString();
        }

        return strtr($this->pattern, $values);
    }
}
