<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Service;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\CircularReferenceException;

/**
 * Orders lines so that each one comes after the lines its formula reads.
 */
final class LineSorter
{
    /**
     * @var array<string, string[]>
     */
    private array $references = [];

    /**
     * @var array<string, true>
     */
    private array $done = [];

    /**
     * @param array<string, string[]> $references Line code => codes read by its formula
     *
     * @return string[]
     *
     * @throws CircularReferenceException
     */
    public function sort(array $references): array
    {
        $this->references = $references;
        $this->done = [];

        foreach (array_keys($references) as $code) {
            $this->visit((string) $code, []);
        }

        return array_map('strval', array_keys($this->done));
    }

    /**
     * @param string[] $path Lines being visited
     */
    private function visit(string $code, array $path): void
    {
        if (isset($this->done[$code])) {
            return;
        }

        $start = array_search($code, $path, true);

        if (false !== $start) {
            throw new CircularReferenceException([...array_slice($path, (int) $start), $code]);
        }

        foreach ($this->references[$code] ?? [] as $reference) {
            $this->visit($reference, [...$path, $code]);
        }

        $this->done[$code] = true;
    }
}
