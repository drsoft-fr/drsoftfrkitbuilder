<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Application\Normalizer;

use DrSoftFr\Module\KitBuilder\Application\Exception\Model\InvalidModelDataException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Reads decoded JSON without trusting it: every value has the expected type, or the reading stops
 * with the path of the problem. A field nobody reads is refused too: it is a typing error, or data of
 * a newer version of the module that would be lost.
 */
final class DataReader
{
    /**
     * Largest value of the ID columns.
     */
    private const MAX_ID = 4294967295;

    /**
     * @var array<string, true>
     */
    private array $read = [];

    /**
     * @param array<mixed> $data
     */
    private function __construct(private readonly array $data, public readonly string $path)
    {
    }

    /**
     * @template T
     *
     * @param callable(self): T $build Reads all the fields of the object
     *
     * @return T
     */
    public static function read(mixed $data, callable $build, string $path = ''): mixed
    {
        if (!is_array($data)) {
            throw new InvalidModelDataException($path, 'an object is expected');
        }

        $reader = new self($data, $path);
        $result = $build($reader);

        foreach (array_keys($data) as $key) {
            if (!isset($reader->read[(string) $key])) {
                throw $reader->error((string) $key, 'unknown field');
            }
        }

        return $result;
    }

    public function isNull(string $key): bool
    {
        return null === $this->value($key);
    }

    public function string(string $key): string
    {
        $value = $this->value($key);

        return is_string($value) ? $value : throw $this->error($key, 'a text is expected');
    }

    public function nullableString(string $key): ?string
    {
        return $this->isNull($key) ? null : $this->string($key);
    }

    public function bool(string $key): bool
    {
        $value = $this->value($key);

        return is_bool($value) ? $value : throw $this->error($key, 'true or false is expected');
    }

    /**
     * Zero or more.
     */
    public function int(string $key): int
    {
        $value = $this->value($key);

        return is_int($value) && $value >= 0 ? $value : throw $this->error($key, 'a whole number is expected');
    }

    public function id(string $key): int
    {
        return $this->checkedId($this->value($key), $key);
    }

    public function nullableId(string $key): ?int
    {
        return $this->isNull($key) ? null : $this->id($key);
    }

    /**
     * Numbers travel as text: a JSON number would go through a float.
     */
    public function number(string $key): Rational
    {
        try {
            return Rational::fromString($this->string($key));
        } catch (NumberConstraintException|NumberOverflowException) {
            throw $this->error($key, 'a decimal number is expected');
        }
    }

    public function nullableNumber(string $key): ?Rational
    {
        return $this->isNull($key) ? null : $this->number($key);
    }

    /**
     * @template T
     *
     * @param callable(self): T $build
     *
     * @return T
     */
    public function object(string $key, callable $build): mixed
    {
        return self::read($this->value($key), $build, $this->pathOf($key));
    }

    /**
     * @return array<int, mixed>
     */
    private function list(string $key): array
    {
        return $this->checkedList($this->value($key), $key);
    }

    /**
     * @template T
     *
     * @param callable(self): T $build
     *
     * @return array<int, T>
     */
    public function objects(string $key, callable $build): array
    {
        return $this->buildAll($this->list($key), $build, $key);
    }

    /**
     * @template T
     *
     * @param callable(self): T $build
     *
     * @return array<int, array<int, T>>
     */
    public function objectLists(string $key, callable $build): array
    {
        $lists = [];

        foreach ($this->list($key) as $index => $list) {
            $lists[] = $this->buildAll($this->checkedList($list, $key . '.' . $index), $build, $key . '.' . $index);
        }

        return $lists;
    }

    /**
     * @return int[]
     */
    public function ids(string $key): array
    {
        $ids = [];

        foreach ($this->list($key) as $index => $id) {
            $ids[] = $this->checkedId($id, $key . '.' . $index);
        }

        return $ids;
    }

    /**
     * @return array<int, int> IDs by ID
     */
    public function idMap(string $key): array
    {
        $value = $this->value($key);

        if (!is_array($value)) {
            throw $this->error($key, 'an object is expected');
        }

        $map = [];

        foreach ($value as $from => $to) {
            // PHP gives integer keys to a decoded object whose names are whole numbers.
            $map[$this->checkedId($from, $key)] = $this->checkedId($to, $key . '.' . $from);
        }

        return $map;
    }

    /**
     * @return array<string, string> Texts by name
     */
    public function texts(string $key): array
    {
        return $this->object($key, static function (self $texts): array {
            $read = [];

            foreach (array_keys($texts->data) as $name) {
                $read[(string) $name] = $texts->string((string) $name);
            }

            return $read;
        });
    }

    public function error(string $key, string $problem): InvalidModelDataException
    {
        return new InvalidModelDataException($this->pathOf($key), $problem);
    }

    /**
     * @template T
     *
     * @param array<int, mixed> $items
     * @param callable(self): T $build
     *
     * @return array<int, T>
     */
    private function buildAll(array $items, callable $build, string $key): array
    {
        $objects = [];

        foreach ($items as $index => $item) {
            $objects[] = self::read($item, $build, $this->pathOf($key) . '.' . $index);
        }

        return $objects;
    }

    /**
     * @return array<int, mixed>
     */
    private function checkedList(mixed $value, string $key): array
    {
        return is_array($value) && array_is_list($value) ? $value : throw $this->error($key, 'a list is expected');
    }

    private function checkedId(mixed $value, string $key): int
    {
        return is_int($value) && $value > 0 && $value <= self::MAX_ID
            ? $value
            : throw $this->error($key, 'an ID is expected');
    }

    private function value(string $key): mixed
    {
        $this->read[$key] = true;

        return array_key_exists($key, $this->data) ? $this->data[$key] : throw $this->error($key, 'missing');
    }

    private function pathOf(string $key): string
    {
        return '' === $this->path ? $key : $this->path . '.' . $key;
    }
}
