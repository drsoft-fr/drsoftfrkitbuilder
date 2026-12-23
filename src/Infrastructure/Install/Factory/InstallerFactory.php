<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Install\Factory;

use DrSoftFr\Module\KitBuilder\Infrastructure\Install\Installer;

final class InstallerFactory
{
    public static function create(): Installer
    {
        return new Installer();
    }
}
