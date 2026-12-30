<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Language\LocaleManager;
use DockLingua\Strings\OptionStrings;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Module;
use WC_Email;

defined('ABSPATH') || exit;

/**
 * Sends emails to customers in the language of their order and to the staff in the language of their account.
 */
final class Emails implements Module
{
    private ?string $orderLanguage = null;

    /** @var list<array{language: string, locale: bool}> Languages to come back to after the emails being sent. */
    private array $stack = [];

    public function __construct(
        private readonly OrderLanguage $orders,
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly LocaleManager $locales,
        private readonly OptionStrings $options,
        private readonly StringTranslator $strings,
    ) {
    }

    public function register(): void
    {
        add_filter('woocommerce_email_actions', $this->watchActions(...), PHP_INT_MAX);
        add_action('woocommerce_before_resend_order_emails', $this->rememberLanguage(...), PHP_INT_MIN);
        add_action('woocommerce_after_resend_order_email', $this->forgetLanguage(...), PHP_INT_MAX);

        add_filter('woocommerce_allow_switching_email_locale', $this->replaceSwitching(...), 10, 2);
        add_filter('woocommerce_allow_restoring_email_locale', $this->replaceRestoring(...));
        add_filter('woocommerce_email_get_option', $this->translateOption(...), 5, 4);
    }

    /**
     * @param list<string> $actions Actions that trigger emails.
     * @return list<string>
     */
    public function watchActions(array $actions): array
    {
        foreach ($actions as $action) {
            add_action("{$action}_notification", $this->rememberLanguage(...), PHP_INT_MIN);
            add_action("{$action}_notification", $this->forgetLanguage(...), PHP_INT_MAX);
        }

        return $actions;
    }

    /**
     * @param mixed $subject Order, booking, its id, or an array with one of them.
     */
    public function rememberLanguage(mixed $subject = null): void
    {
        $this->orderLanguage = $this->orders->of(is_array($subject) ? $subject['order_id'] ?? reset($subject) : $subject);
    }

    public function forgetLanguage(): void
    {
        $this->orderLanguage = null;
    }

    /**
     * The mechanism of WooCommerce knows only the language of the site.
     */
    public function replaceSwitching(bool $allowed, WC_Email $email): bool
    {
        $this->switchLanguage($email);

        return false;
    }

    public function replaceRestoring(): bool
    {
        $this->restoreLanguage();

        return false;
    }

    public function switchLanguage(WC_Email $email): void
    {
        $language = $email->is_customer_email()
            ? $this->orderLanguage ?? $this->orders->of($email->object) ?? $this->context->currentOrDefault()
            : $this->staffLanguage((string) $email->get_recipient());

        $this->stack[] = ['language' => $this->context->current(), 'locale' => $this->locales->push($language)];
        $this->context->switchTo($language);
    }

    public function restoreLanguage(): void
    {
        $previous = array_pop($this->stack);

        if ($previous === null) {
            return;
        }

        $this->context->switchTo($previous['language']);

        if ($previous['locale']) {
            restore_previous_locale();
        }
    }

    /**
     * Settings are read once, possibly in another language than the email is sent in.
     */
    public function translateOption(mixed $value, WC_Email $email, mixed $unused = null, mixed $key = ''): mixed
    {
        if (!is_string($value) || $this->stack === []) {
            return $value;
        }

        $option = "woocommerce_{$email->id}_settings";
        $settings = $this->options->original($option);
        $original = is_array($settings) && is_string($settings[$key] ?? null) && $settings[$key] !== '' ? $settings[$key] : $value;

        return $this->strings->byName(OptionStrings::domain($option), "[{$option}]{$key}") ?? $original;
    }

    private function staffLanguage(string $recipients): string
    {
        $user = get_user_by('email', trim(explode(',', $recipients)[0]));
        $locale = $user ? get_user_meta($user->ID, 'locale', true) : '';

        return ($locale ? $this->languages->byLocale((string) $locale)?->code : null) ?? $this->context->default();
    }
}
