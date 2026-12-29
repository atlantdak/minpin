<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

use MinPin\Modules\Appointment\Rest\Settings\SettingsEnvironmentInterface;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Brand\Brand;

/** Nothing is touched until a method is called. */
final class WpEmailRenderEnvironment implements EmailRenderEnvironmentInterface
{
    /** @param SettingsEnvironmentInterface $media checks and finds Media Library pictures */
    public function __construct(private readonly SettingsEnvironmentInterface $media)
    {
    }

    public function siteTitle(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    public function siteUrl(): string
    {
        return (string) home_url();
    }

    public function language(): string
    {
        return (string) get_bloginfo('language');
    }

    public function isRtl(): bool
    {
        return is_rtl();
    }

    public function footerText(): string
    {
        $text = get_option('minpin_email_footer_text', false);

        return is_string($text)
            ? (string) apply_filters('minpin_translate_string', $text, 'minpin_email_footer_text')
            : EmailRenderer::STANDARD_FOOTER;
    }

    public function logoUrl(int $attachmentId): string
    {
        // Checked again: the picture may have been deleted since it was chosen.
        $url = $this->media->isEmailLogoAttachment($attachmentId) ? $this->media->attachmentUrl($attachmentId) : '';

        return $url ?: (string) get_option('minpin_email_logo_url', '') ?: Brand::current()->emailLogo();
    }

    public function accountUrl(): string
    {
        $page = (new SettingsAdapter())->getCustomerAccountPageId();

        return ($page > 0 ? (string) get_permalink($page) : '') ?: (string) home_url();
    }
}
