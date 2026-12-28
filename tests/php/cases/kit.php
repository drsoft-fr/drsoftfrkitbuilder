<?php

declare(strict_types=1);

/*
 * Kit status transitions (specification §7.7). Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\InvalidKitTransitionException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitConstraintException;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

$now = new DateTimeImmutable('2030-01-02 03:04:05');
$refused = static function (callable $action, string $exception) use ($check): void {
    $thrown = null;

    try {
        $action();
    } catch (Throwable $t) {
        $thrown = $t;
    }

    $check($thrown instanceof $exception, "$exception expected, got " . get_debug_type($thrown) . '.');
};

$kit = Kit::adopt(10, 1, []);
$check($kit->status() === KitStatus::New && null === $kit->lastSyncRevision(), 'An adopted kit is new.');
$kit->markToResync();
$check($kit->status() === KitStatus::New, 'A kit never published stays new.');
$refused(static fn () => $kit->markSynced(1, 2, $now), InvalidKitTransitionException::class);
$check($kit->status() === KitStatus::New && null === $kit->lastSyncDate(), 'A refused transition changes nothing.');

$kit->markSynced(2, 2, $now);
$check($kit->status() === KitStatus::Synced && $kit->lastSyncRevision() === 2 && $kit->lastSyncDate() === $now, 'A publish of the current revision syncs the kit.');
$kit->changeParameters(['LENGTH' => Rational::fromInt(50)]);
$check($kit->status() === KitStatus::ToResync && $kit->parameters()['LENGTH']->toInt() === 50, 'New parameters need a resync.');
$kit->markSyncedButOutdated(3, $now);
$check($kit->status() === KitStatus::ToResync && $kit->lastSyncRevision() === 3, 'A publish overtaken by a change needs a resync.');
$refused(static fn () => $kit->markSynced(2, 2, $now), InvalidKitTransitionException::class);

$kit->markError();
$kit->markToResync();
$check($kit->status() === KitStatus::Error, 'A component change does not hide an error.');
$kit->markSynced(3, 3, $now);
$check($kit->status() === KitStatus::Synced, 'A successful publish clears the error.');

$check(Kit::restore(10, 1, [], KitStatus::Error, null, null, 0)->status() === KitStatus::Error, 'The first publish may have failed.');
$refused(static fn () => Kit::restore(10, 1, [], KitStatus::Synced, null, null, 0), KitConstraintException::class);
$refused(static fn () => Kit::restore(10, 1, [], KitStatus::New, 1, $now, 0), KitConstraintException::class);
$refused(static fn () => Kit::restore(10, 1, [], KitStatus::Synced, 1, null, 0), KitConstraintException::class);
$refused(static fn () => Kit::adopt(0, 1, []), KitConstraintException::class);

$kit = Kit::restore(10, 1, ['LENGTH' => Rational::fromInt(50)], KitStatus::Synced, 3, $now, 7);
$kit->changeParameters(['LENGTH' => Rational::fromString('50.000000')]);
$check($kit->status() === KitStatus::Synced, 'Saving the same parameters needs no resync.');
$kit->changeParameters([]);
$check($kit->status() === KitStatus::ToResync && $kit->lockVersion === 7, 'Removing a parameter needs a resync; the lock version stays the one that was read.');
