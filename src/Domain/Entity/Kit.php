<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Entity;

use DateTimeImmutable;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\InvalidKitTransitionException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Link between one kit product and one model (specification §1.3). The status only changes through
 * the methods below (§7.7).
 *
 * Saving is conditional: the repository writes "WHERE lock_version = lockVersion" and adds 1
 * (§7.6). A kit is loaded before the final check of a publish, so a change saved in between makes the
 * save fail instead of being overwritten by "synced".
 */
final class Kit
{
    /**
     * @param array<string, Rational> $parameters Parameter code => value set on this kit
     */
    private function __construct(
        public readonly int $productId,
        public readonly int $modelId,
        private array $parameters,
        private KitStatus $status,
        private ?int $lastSyncRevision,
        private ?DateTimeImmutable $lastSyncDate,
        public readonly int $lockVersion
    ) {
        if ($productId < 1 || $modelId < 1) {
            throw new KitConstraintException('A kit needs a product and a model.');
        }
    }

    /**
     * @param array<string, Rational> $parameters
     */
    public static function adopt(int $productId, int $modelId, array $parameters): self
    {
        return new self($productId, $modelId, $parameters, KitStatus::New, null, null, 0);
    }

    /**
     * Rebuilds a stored kit, for repositories only.
     *
     * @param array<string, Rational> $parameters
     */
    public static function restore(
        int $productId,
        int $modelId,
        array $parameters,
        KitStatus $status,
        ?int $lastSyncRevision,
        ?DateTimeImmutable $lastSyncDate,
        int $lockVersion
    ): self {
        if ((null === $lastSyncRevision) !== (null === $lastSyncDate)) {
            throw new KitConstraintException('The last sync needs both a revision and a date.');
        }

        // An error may come before the first successful publish; the other statuses cannot.
        if (KitStatus::Error !== $status && (KitStatus::New === $status) !== (null === $lastSyncRevision)) {
            throw new KitConstraintException(sprintf('The status "%s" does not fit the last sync.', $status->value));
        }

        return new self($productId, $modelId, $parameters, $status, $lastSyncRevision, $lastSyncDate, $lockVersion);
    }

    /**
     * A publish succeeded and nothing changed meanwhile.
     *
     * @param int $publishedRevision Model revision of the publish plan
     * @param int $currentRevision Model revision now
     */
    public function markSynced(int $publishedRevision, int $currentRevision, DateTimeImmutable $date): void
    {
        if ($publishedRevision !== $currentRevision) {
            throw new InvalidKitTransitionException(sprintf(
                'Revision %d was published, but the model is at revision %d.',
                $publishedRevision,
                $currentRevision
            ));
        }

        $this->recordSync($publishedRevision, $date);
        $this->status = KitStatus::Synced;
    }

    /**
     * A publish succeeded, but the model or a component changed while it was running.
     */
    public function markSyncedButOutdated(int $publishedRevision, DateTimeImmutable $date): void
    {
        $this->recordSync($publishedRevision, $date);
        $this->status = KitStatus::ToResync;
    }

    /**
     * The model, a parameter or a component changed. A kit never published stays new, and an error
     * stays until a publish succeeds.
     *
     * To be saved even when the status does not change: the new lock version is what tells a
     * publish being finished that its data is out of date.
     */
    public function markToResync(): void
    {
        if (KitStatus::Synced === $this->status) {
            $this->status = KitStatus::ToResync;
        }
    }

    /**
     * A publish failed, or a component was deleted or disabled.
     */
    public function markError(): void
    {
        $this->status = KitStatus::Error;
    }

    /**
     * @param array<string, Rational> $parameters
     *
     * @return bool False when the kit already has these values: nothing to save
     */
    public function changeParameters(array $parameters): bool
    {
        if ($this->hasParameters($parameters)) {
            return false;
        }

        $this->parameters = $parameters;
        $this->markToResync();

        return true;
    }

    /**
     * @return array<string, Rational>
     */
    public function parameters(): array
    {
        return $this->parameters;
    }

    public function status(): KitStatus
    {
        return $this->status;
    }

    public function lastSyncRevision(): ?int
    {
        return $this->lastSyncRevision;
    }

    public function lastSyncDate(): ?DateTimeImmutable
    {
        return $this->lastSyncDate;
    }

    /**
     * @param array<string, Rational> $parameters
     */
    private function hasParameters(array $parameters): bool
    {
        if (count($parameters) !== count($this->parameters)) {
            return false;
        }

        foreach ($parameters as $code => $value) {
            if (!isset($this->parameters[$code]) || !$this->parameters[$code]->equals($value)) {
                return false;
            }
        }

        return true;
    }

    private function recordSync(int $revision, DateTimeImmutable $date): void
    {
        if ($revision < 1 || (null !== $this->lastSyncRevision && $revision < $this->lastSyncRevision)) {
            throw new InvalidKitTransitionException(sprintf('Revision %d cannot follow the last published one.', $revision));
        }

        $this->lastSyncRevision = $revision;
        $this->lastSyncDate = $date;
    }
}
