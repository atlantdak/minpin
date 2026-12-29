<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Emails;

use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Handlers\EmailsSettingsHandler;
use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\Modules\Appointment\Rest\Settings\SettingsEnvironmentInterface;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Emails\Design\EmailDesignOption;
use MinPin\WordPress\Emails\Design\EmailDesignPresets;
use MinPin\WordPress\Emails\Design\EmailRenderer;
use MinPin\WordPress\Emails\Design\EmailRenderEnvironmentInterface;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailDefinition;
use MinPin\WordPress\Emails\CustomNotification;
use MinPin\WordPress\Emails\NotificationChannels;
use MinPin\WordPress\Emails\PlaceholderCatalog;

/**
 * What the "Customer emails" screens need besides the values of the settings.
 */
final class EmailCatalogPresenter
{
    /** @param \Closure(): bool $isMultilingual whether a translation plugin runs the site in several languages */
    public function __construct(
        private readonly EmailCatalog $emails,
        private readonly EmailsSettingsHandler $settings,
        private readonly OptionStoreInterface $options,
        private readonly SettingsEnvironmentInterface $env,
        private readonly EmailRenderEnvironmentInterface $site,
        private readonly SettingsAdapter $booking,
        private readonly EmailPreviewService $preview,
        private readonly \Closure $isMultilingual,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $samples  = $this->preview->sampleValues();
        $channels = NotificationChannels::all();
        $events   = self::events();

        return [
            'confirmation_mode' => $this->booking->getConfirmationMode()->value,
            'online_cancel'     => $this->booking->isUserCanCancelBooking(),
            // The "Account created" email goes out unless this is account_creation_disabled.
            'account_creation'  => $this->booking->getCustomerAccountCreationMode(),
            'multilingual'      => ($this->isMultilingual)(),
            'site'              => [
                'title' => $this->site->siteTitle(),
                'link'  => EmailRenderer::shortUrl($this->site->siteUrl()),
            ],
            'logo'              => $this->logo(),
            'brand_logo'        => Brand::current()->emailLogo(),
            'footer'            => ['default' => EmailRenderer::STANDARD_FOOTER],
            'emails'            => array_map(
                static fn (EmailDefinition $email): array => [
                    'key'          => $email->key,
                    'audience'     => $email->audience,
                    'label'        => $email->label,
                    'modes'        => $email->modes,
                    'when'         => $email->custom === null ? $email->when : ['all' => $events[$email->custom->event]],
                    'requires'     => $email->requires,
                    'button'       => $email->hasButton(),
                    'timed'        => $email->timed,
                    'channel'      => $email->channel,
                    'custom'       => $email->custom?->toArray(),
                    'placeholders' => $email->placeholders,
                ],
                $this->emails->all(),
            ),
            // What the owner's own notifications can be about.
            'events'            => array_map(
                static fn (string $id, string $label): array => ['id' => $id, 'label' => $label],
                array_keys($events),
                $events,
            ),
            'channels'          => array_map(
                static fn (string $id, array $channel): array => ['id' => $id] + $channel,
                array_keys($channels),
                $channels,
            ),
            'placeholders'      => array_map(
                static fn (array $placeholder): array => $placeholder + ['sample' => $samples[$placeholder['tag']] ?? ''],
                (new PlaceholderCatalog())->everything(),
            ),
            'presets'           => (new EmailDesignPresets())->all(),
            'fonts'             => array_map(
                static fn (FieldOption $font): array => ['value' => $font->value, 'label' => $font->label],
                $this->settings->describe()->fields()['design_font']->options,
            ),
        ];
    }

    /** @return array{id: int, url: string, source: 'media'|'url'|'none'} the saved logo, as emails show it */
    private function logo(): array
    {
        $id  = (int) (new EmailDesignOption($this->options->get(...)))->get()['design_logo_id'];
        $url = $this->env->isEmailLogoAttachment($id) ? $this->env->attachmentUrl($id) : '';
        if ($url !== '') {
            return ['id' => $id, 'url' => $url, 'source' => 'media'];
        }
        $url = (string) $this->options->get('minpin_email_logo_url', '');

        return ['id' => 0, 'url' => $url, 'source' => $url === '' ? 'none' : 'url'];
    }

    /** @return array<string, string> CustomNotification::EVENTS and when each is */
    private static function events(): array
    {
        return [
            'booked'    => __('When somebody books or you add a booking', 'minpin'),
            'confirmed' => __('When a booking becomes confirmed', 'minpin'),
            'changed'   => __('When the time, service, employee or place changes', 'minpin'),
            'cancelled' => __('When a booking is cancelled', 'minpin'),
            'no_show'   => __('When a customer is marked as a no-show', 'minpin'),
            'before'    => __('Before a visit', 'minpin'),
            'after'     => __('After a visit', 'minpin'),
        ];
    }
}
