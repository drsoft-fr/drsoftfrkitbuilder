<?php

declare(strict_types=1);

/*
 * Attach a product to a model, change its parameters, detach it (specification §7.6, §9.3). Loaded
 * by run.php.
 */

use DrSoftFr\Module\KitBuilder\Application\Command\AdoptKitCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\ChangeKitParametersCommand;
use DrSoftFr\Module\KitBuilder\Application\Command\DetachKitCommand;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\AdoptKitCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\ChangeKitParametersCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\CommandHandler\DetachKitCommandHandler;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InactiveModelException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\InvalidKitParametersException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductIsComponentException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductNotFoundException;
use DrSoftFr\Module\KitBuilder\Application\Exception\Kit\ProductWithoutCombinationsException;
use DrSoftFr\Module\KitBuilder\Application\Exception\MultistoreEnabledException;
use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Application\Port\KitModelReaderInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\KitProductCheckerInterface;
use DrSoftFr\Module\KitBuilder\Application\Port\MultistoreCheckerInterface;
use DrSoftFr\Module\KitBuilder\Domain\Entity\Kit;
use DrSoftFr\Module\KitBuilder\Domain\Entity\KitModel;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitChangedException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Kit\KitNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Model\ModelNotFoundException;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitModelRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\Repository\KitRepositoryInterface;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\KitModel\DeletedModel;

$data = require __DIR__ . '/../fixtures/model.php';
$code = $data['parameters'][0]['code'];

$models = new class() implements KitModelRepositoryInterface, KitModelReaderInterface {
    /** @var array<int, KitModel> */
    public array $stored = [];
    /** @var string[] */
    public array $using = [];

    public function find(int $id): ?KitModel
    {
        return $this->stored[$id] ?? null;
    }

    public function save(KitModel $model, ?int $employeeId, ?string $creationKey = null): KitModel
    {
        throw new LogicException('Not used here.');
    }

    public function delete(int $id): DeletedModel
    {
        throw new LogicException('Not used here.');
    }

    public function activeModels(): array
    {
        return [];
    }

    public function modelsUsing(int $productId): array
    {
        return $this->using;
    }
};
$normalizer = new KitModelNormalizer();
$models->stored[1] = $normalizer->denormalize($data, 1, 1, 0);
$models->stored[2] = $normalizer->denormalize(['active' => false] + $data, 2, 1, 0);

$kits = new class() implements KitRepositoryInterface {
    public ?Kit $stored = null;
    public int $writes = 0;

    public function find(int $productId): ?Kit
    {
        return null === $this->stored ? null : clone $this->stored;
    }

    public function add(Kit $kit): void
    {
        ++$this->writes;
        $this->stored = $kit;
    }

    public function save(Kit $kit): void
    {
        ++$this->writes;
        $this->stored = $kit;
    }

    public function remove(int $productId): void
    {
        ++$this->writes;
        $this->stored = null;
    }
};
$products = new class() implements KitProductCheckerInterface {
    public function acceptsCombinations(int $productId): ?bool
    {
        return [10 => true, 12 => false][$productId] ?? null;
    }
};
$multistore = new class() implements MultistoreCheckerInterface {
    public bool $enabled = false;

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
};
$refused = static function (callable $action, string $exception, string $message) use ($check, $kits): void {
    $before = $kits->writes;
    $thrown = null;

    try {
        $action();
    } catch (Throwable $t) {
        $thrown = $t;
    }

    $check($thrown instanceof $exception, "$message $exception expected, got " . get_debug_type($thrown) . '.');
    $check($kits->writes === $before, "$message Nothing may be written.");
};

$adopt = new AdoptKitCommandHandler($kits, $models, $models, $products, $multistore);
$change = new ChangeKitParametersCommandHandler($kits, $models, $multistore);
$detach = new DetachKitCommandHandler($kits, $multistore);

$multistore->enabled = true;
$refused(static fn () => $adopt(new AdoptKitCommand(10, 1)), MultistoreEnabledException::class, 'Attach with multistore.');
$refused(static fn () => $change(new ChangeKitParametersCommand(10, 1, 0, [])), MultistoreEnabledException::class, 'Change with multistore.');
$refused(static fn () => $detach(new DetachKitCommand(10)), MultistoreEnabledException::class, 'Detach with multistore.');
$multistore->enabled = false;

$refused(static fn () => $adopt(new AdoptKitCommand(10, 9)), ModelNotFoundException::class, 'Unknown model.');
$refused(static fn () => $adopt(new AdoptKitCommand(10, 2)), InactiveModelException::class, 'Disabled model.');
$refused(static fn () => $adopt(new AdoptKitCommand(11, 1)), ProductNotFoundException::class, 'Unknown product.');
$refused(static fn () => $adopt(new AdoptKitCommand(0, 1)), ProductNotFoundException::class, 'No product chosen.');
$refused(static fn () => $adopt(new AdoptKitCommand(12, 1)), ProductWithoutCombinationsException::class, 'Pack or virtual product.');
$models->using = ['Alpha'];
$refused(static fn () => $adopt(new AdoptKitCommand(10, 1)), ProductIsComponentException::class, 'Component of a model.');
$models->using = [];
$refused(static fn () => $change(new ChangeKitParametersCommand(10, 1, 0, [])), KitNotFoundException::class, 'Not a kit.');

$adopt(new AdoptKitCommand(10, 1));
$check($kits->stored?->status() === KitStatus::New && [] === $kits->stored->parameters(), 'A product that was just attached is new, with the values of the model.');

$check($change(new ChangeKitParametersCommand(10, 1, 0, [$code => '12.5'])), 'A change is announced.');
$check($kits->stored->parameters()[$code]->toString() === '12.5', 'The value of the kit is stored.');
$writes = $kits->writes;
$changed = $change(new ChangeKitParametersCommand(10, 1, 7, [$code => '12.50']));
$check(!$changed && $kits->writes === $writes, 'The same values sent again succeed, and write nothing.');
$refused(static fn () => $change(new ChangeKitParametersCommand(10, 1, 7, [$code => '13'])), KitChangedException::class, 'Old version.');
$refused(static fn () => $change(new ChangeKitParametersCommand(10, 1, 7, [$code => '12.5', 'DELETED' => '5'])), KitChangedException::class, 'Parameter deleted from the model since.');
$refused(static fn () => $change(new ChangeKitParametersCommand(10, 2, 0, [$code => '13'])), KitChangedException::class, 'Attached to another model since.');

foreach (['', 'abc', '1e3', '1.1234567', '100000000000000', '99999999999999999999'] as $text) {
    $refused(static fn () => $change(new ChangeKitParametersCommand(10, 1, 0, [$code => $text])), InvalidKitParametersException::class, "Value \"$text\".");
}

$wrong = [];

try {
    $change(new ChangeKitParametersCommand(10, 1, 0, [$code => '1', 'OTHER' => '1', 'x' => 'y']));
} catch (InvalidKitParametersException $e) {
    $wrong = $e->codes;
}

$check($wrong === ['OTHER', 'x'], 'Every wrong parameter is named, and only those.');
$change(new ChangeKitParametersCommand(10, 1, 0, []));
$check([] === $kits->stored->parameters(), 'Without a value, the kit follows the model again.');
$detach(new DetachKitCommand(10));
$check(null === $kits->stored, 'Detach.');
