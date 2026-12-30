<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Addons;

use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\Steps\SlugsStep;
use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

final class Pro implements SourceAddon
{
    public const SLUG = 'polylang-pro';

    public function __construct(
        private readonly PolylangData $data,
        private readonly SlugsStep $slugs,
    ) {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Everything Polylang does, plus translated URL slugs, shared slugs, field rules of ACF and languages hidden from visitors.', 'docklingua');
    }

    public function steps(): array
    {
        return $this->data->isComplete() ? [$this->slugs] : [];
    }
}
