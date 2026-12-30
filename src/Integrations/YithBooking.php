<?php

declare(strict_types=1);

namespace DockLingua\Integrations;

use DockLingua\Integrations\WooCommerce\Emails;
use DockLingua\Support\Module;
use WC_Email;

defined('ABSPATH') || exit;

/**
 * Sends booking emails in the language of the booking. YITH Booking does not use the WooCommerce mechanism for it.
 */
final class YithBooking implements Module
{
    public function __construct(private readonly Emails $emails)
    {
    }

    public function register(): void
    {
        add_action('yith_wcbk_email_before_sending', $this->start(...));
        add_action('yith_wcbk_email_after_sending', $this->finish(...));
    }

    public function start(WC_Email $email): void
    {
        $this->emails->switchLanguage($email);
        $this->refreshDefaults($email);
    }

    public function finish(WC_Email $email): void
    {
        $this->emails->restoreLanguage();
        $this->refreshDefaults($email);
    }

    /**
     * Default subjects and headings are translated once, when the email object is created.
     */
    private function refreshDefaults(WC_Email $email): void
    {
        if (is_callable([$email, 'set_default_params'])) {
            $email->set_default_params();
        }
    }
}
