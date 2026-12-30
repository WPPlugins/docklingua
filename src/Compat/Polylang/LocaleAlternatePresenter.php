<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use Yoast\WP\SEO\Presenters\Abstract_Indexable_Presenter;

defined('ABSPATH') || exit;

/**
 * The og:locale:alternate tag of Yoast SEO for one language the page is translated into.
 */
final class LocaleAlternatePresenter extends Abstract_Indexable_Presenter
{
    /** @var string */
    protected $key = 'og:locale:alternate';

    public function __construct(private readonly string $locale)
    {
    }

    /**
     * @return string
     */
    public function present()
    {
        return sprintf('<meta property="og:locale:alternate" content="%s" />', esc_attr($this->get()));
    }

    /**
     * @return string
     */
    public function get()
    {
        return $this->locale;
    }
}
