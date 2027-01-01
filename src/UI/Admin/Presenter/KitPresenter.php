<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Presenter;

use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Kit\KitStatus;
use drsoftfrkitbuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Words and colours of a kit, the same in the grid and on the page of the kit.
 */
final class KitPresenter
{
    public const STATUS_LABELS = [
        'new' => 'Never published',
        'synced' => 'In sync',
        'to_resync' => 'To resync',
        'error' => 'In error',
    ];

    private const STATUS_COLORS = [
        'new' => '#6c868e',
        'synced' => '#3b7d3f',
        'to_resync' => '#ffc46d',
        'error' => '#c0392b',
    ];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /**
     * @return array{label: string, color: string}
     */
    public function status(KitStatus $status): array
    {
        return [
            'label' => $this->translate(self::STATUS_LABELS[$status->value]),
            'color' => self::STATUS_COLORS[$status->value],
        ];
    }

    /**
     * @return array<string, string> Status by label, for a choice field
     */
    public function statusChoices(): array
    {
        $choices = [];

        foreach (KitStatus::cases() as $status) {
            $choices[$this->status($status)['label']] = $status->value;
        }

        return $choices;
    }

    public function productName(int $productId, ?string $name): string
    {
        return null === $name || '' === $name ? '#' . $productId : $name;
    }

    private function translate(string $message): string
    {
        return $this->translator->trans($message, [], drsoftfrkitbuilder::TRANSLATION_DOMAIN);
    }
}
