<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Modules\Appointment\Reminders\ReminderTiming;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\CommaListStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\DesignKeyStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EmailLookStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EmailTextStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Fields\InvalidSetting;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\WordPress\Emails\Design\EmailDesign;
use MinPin\WordPress\Emails\Design\EmailDesignOption;
use MinPin\WordPress\Emails\Design\EmailRenderer;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailDefinition;
use MinPin\WordPress\Emails\EmailFormat;
use MinPin\WordPress\Emails\EmailOptions;
use MinPin\WordPress\Emails\NotificationChannels;
use MinPin\WordPress\Emails\StandardEmailTexts;

/**
 * "Customer emails" settings on the options emails read: sender, look, and one section
 * per email with its switch and texts. All emails are described in every
 * confirmation mode. The design_* sections are the blocks of the email design.
 */
final class EmailsSettingsHandler extends AbstractFieldGroupHandler
{
    private const ACCOUNT_TEXT = EmailCatalog::ACCOUNT . '_text';

    public function groupId(): string
    {
        return 'emails';
    }

    public function describe(): SettingsGroupDescriptor
    {
        $sections = [
            new SettingSection('sender', __('Sender', 'minpin'), null, $this->senderFields()),
            new SettingSection('look', __('Look', 'minpin'), null, $this->lookFields()),
        ];
        $emails    = (new EmailCatalog())->all();
        [$standards, $buttonLabel] = $this->env->inSiteLocale(fn (): array => [
            $this->standardTexts($emails),
            EmailDesign::standardButtonLabel(),
        ]);
        $cancelHint = $this->cancelLinkHint();
        foreach ($emails as $email) {
            $sections[] = new SettingSection(
                $email->key,
                $email->label,
                null,
                $this->emailFields($email, $standards[$email->key], match (true) {
                    $email->key === EmailCatalog::ACCOUNT => __('Keep {customer_account_setup_link} in your text: customers choose their password with it.', 'minpin'),
                    $email->hasButton()                   => $cancelHint,
                    default                               => null,
                }),
            );
        }
        $sections = [...$sections, ...$this->designSections($buttonLabel)];

        return new SettingsGroupDescriptor(
            'emails',
            __('Customer emails', 'minpin'),
            __('Who the emails come from, how they look, and which ones go out.', 'minpin'),
            false,
            $sections,
        );
    }

    protected function validateField(SettingField $field, mixed $raw): mixed
    {
        // A logo deleted from the library must not get in the way when it is sent back unchanged.
        if (
            $field->key === 'design_logo_id'
            && $raw === $field->storage->read($this->options, $field)
        ) {
            return $raw;
        }

        $value = parent::validateField($field, $raw);
        if ($value instanceof InvalidSetting) {
            return $value;
        }

        switch ($field->key) {
            case 'email_footer_text':
                return $this->hasOtherFooterTags((string) $value)
                    ? new InvalidSetting(__('Only {site_title} and {site_link} work in the footer.', 'minpin'))
                    : $value;

            case self::ACCOUNT_TEXT:
                if (trim((string) $value) !== '' && !str_contains((string) $value, '{customer_account_setup_link}')) {
                    return new InvalidSetting(__('Keep {customer_account_setup_link} in the text. Without it customers can’t choose a password.', 'minpin'));
                }

                return $field->storage instanceof EmailTextStorage
                    ? EmailTextStorage::normalize($field, (string) $value)
                    : $value;

            case 'design_order':
                return EmailDesign::isFullOrder((array) $value)
                    ? $value
                    : new InvalidSetting(__('Keep every block in the list.', 'minpin'));

            case 'design_details_rows':
                return EmailDesign::normalize($field->key, $value);

            case 'design_logo_id':
                return $value === 0 || $this->env->isEmailLogoAttachment((int) $value)
                    ? $value
                    : new InvalidSetting(__('Choose a PNG, JPG, GIF or WebP image from the Media Library.', 'minpin'));
        }

        if ($field->storage instanceof CommaListStorage && is_array($value)) {
            foreach ($value as $address) {
                if (!is_email($address)) {
                    return new InvalidSetting(sprintf(
                        /* translators: %s: the rejected address. */
                        __('“%s” doesn’t look like an email address.', 'minpin'),
                        $address,
                    ));
                }
            }
        }

        return $field->storage instanceof EmailTextStorage && is_string($value)
            ? EmailTextStorage::normalize($field, $value)
            : $value;
    }

    /**
     * Empty means the fallback the emails use.
     *
     * Both addresses need manage_options (requiresSiteAdmin): whoever sets
     * them receives every booking notice, with customer names and contacts,
     * and minpin_manage_settings can be given to any role.
     *
     * @return list<SettingField>
     */
    private function senderFields(): array
    {
        $wpAdminEmail = $this->env->wpAdminEmail();
        $adminEmail   = $this->options->get('minpin_admin_email', '');
        $adminEmail   = is_string($adminEmail) && $adminEmail !== '' ? $adminEmail : $wpAdminEmail;

        return [
            new SettingField(
                key: 'admin_email',
                type: 'email',
                label: __('Your email for booking notifications', 'minpin'),
                storage: new OptionFieldStorage('minpin_admin_email'),
                default: '',
                help: __('Leave empty to use the WordPress admin email.', 'minpin'),
                fallback: $wpAdminEmail,
                requiresSiteAdmin: true,
            ),
            new SettingField(
                key: 'from_email',
                type: 'email',
                label: __('From email', 'minpin'),
                storage: new OptionFieldStorage('minpin_from_email'),
                default: '',
                help: __('Leave empty to use your email for booking notifications.', 'minpin'),
                fallback: $adminEmail,
                requiresSiteAdmin: true,
            ),
            new SettingField(
                key: 'from_name',
                type: 'text',
                label: __('From name', 'minpin'),
                storage: new OptionFieldStorage('minpin_from_name'),
                default: '',
                help: __('Leave empty to use your site name.', 'minpin'),
                maxLength: 100,
                fallback: $this->env->siteName(),
            ),
        ];
    }

    /** @return list<SettingField> */
    private function lookFields(): array
    {
        $colors = (new EmailDesignOption($this->options->get(...)))->colorDefaults();

        return [
            // No fallback: emails use only the saved logo; empty = no logo.
            new SettingField(
                key: 'email_logo_url',
                type: 'url',
                label: __('Logo URL', 'minpin'),
                storage: new OptionFieldStorage('minpin_email_logo_url'),
                default: '',
                help: __('An image shown at the top of every email. Leave empty for no logo.', 'minpin'),
            ),
            $this->footerField(),
            $this->color('email_base_color', __('Accent color', 'minpin'), $colors['email_base_color']),
            $this->color('email_bg_color', __('Page background', 'minpin'), $colors['email_bg_color']),
            $this->color('email_body_bg_color', __('Email background', 'minpin'), $colors['email_body_bg_color']),
            $this->color('email_text_color', __('Text color', 'minpin'), $colors['email_text_color']),
        ];
    }

    private function footerField(): SettingField
    {
        return new SettingField(
            key: 'email_footer_text',
            type: 'textarea',
            label: __('Footer text', 'minpin'),
            storage: new OptionFieldStorage('minpin_email_footer_text'),
            default: EmailRenderer::STANDARD_FOOTER,
            help: __('Use {site_title} and {site_link}.', 'minpin'),
            maxLength: 2000,
            plainText: true,
        );
    }

    private function hasOtherFooterTags(string $footer): bool
    {
        preg_match_all('/\{([\w-]+)\}/', $footer, $tags);

        return array_diff(array_map('strtolower', $tags[1]), ['site_title', 'site_link']) !== [];
    }

    private function color(string $key, string $label, string $default): SettingField
    {
        return new SettingField(
            key: $key,
            type: 'color',
            label: $label,
            storage: new EmailLookStorage('minpin_' . $key),
            default: $default,
        );
    }

    /**
     * Options are minpin_<name>_<field>, see EmailOptions.
     *
     * @param array{subject: string, heading: string, text: string} $standard
     * @return list<SettingField>
     */
    private function emailFields(EmailDefinition $email, array $standard, ?string $textHelp): array
    {
        $key     = $email->key;
        $isEmail = $email->channel === NotificationChannels::EMAIL;

        $fields = [
            new SettingField(
                key: $key,
                type: 'toggle',
                label: $email->label,
                storage: new OptionFieldStorage(EmailOptions::name($email->optionName, 'enable')),
                default: !$email->isOffByDefault(),
                help: $this->flagHelp($key),
            ),
            ...($email->timed !== null ? $this->timeFields($email) : []),
            ...($isEmail ? $this->lineFields($email, $standard) : []),
            new SettingField(
                key: $key . '_text',
                type: 'textarea',
                label: __('Text', 'minpin'),
                storage: $this->textStorage($email, 'message'),
                default: '',
                help: $textHelp,
                maxLength: 5000,
                fallback: $standard['text'],
                plainText: true,
            ),
        ];

        // Whoever is listed here gets customer names and contacts.
        if ($isEmail && $email->hasRecipients()) {
            $fields[] = new SettingField(
                key: $key . '_recipients',
                type: 'list',
                label: $email->audience === 'address' ? __('Send to', 'minpin') : __('Also send to', 'minpin'),
                storage: new CommaListStorage(EmailOptions::name($email->optionName, 'recipients')),
                default: [],
                help: $email->audience === 'customer' ? __('They get a copy without the cancel link. The customer does not see them.', 'minpin') : null,
                maxItems: 10,
                itemLabel: __('email address', 'minpin'),
                requiresSiteAdmin: true,
            );
        }

        return $fields;
    }

    /**
     * Only an email has these.
     *
     * @param array{subject: string, heading: string, text: string} $standard
     * @return list<SettingField>
     */
    private function lineFields(EmailDefinition $email, array $standard): array
    {
        $key = $email->key;

        return [
            new SettingField(
                key: $key . '_subject',
                type: 'text',
                label: __('Subject', 'minpin'),
                storage: $this->textStorage($email, 'subject'),
                default: '',
                help: __('The inbox line. Keep it short — phones show about 40 characters.', 'minpin'),
                maxLength: 200,
                fallback: $standard['subject'],
                plainText: true,
            ),
            new SettingField(
                key: $key . '_heading',
                type: 'text',
                label: __('Heading', 'minpin'),
                storage: $this->textStorage($email, 'header'),
                default: '',
                help: __('The large title at the top of the email.', 'minpin'),
                maxLength: 200,
                fallback: $standard['heading'],
                plainText: true,
            ),
        ];
    }

    /** @return list<SettingField> */
    private function timeFields(EmailDefinition $email): array
    {
        $isAfter = $email->timed === 'after';
        $format  = new EmailFormat();
        $times   = [new FieldOption('', $isAfter ? __('The time the visit ends', 'minpin') : __('The time the visit starts', 'minpin'))];
        for ($minutes = 0; $minutes < 24 * 60; $minutes += 30) {
            $time    = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $times[] = new FieldOption($time, html_entity_decode($format->time(new \DateTimeImmutable("2000-01-01 {$time}")), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return [
            new SettingField(
                key: $email->key . '_lead_hours',
                type: 'number',
                label: $isAfter ? __('Send after the visit', 'minpin') : __('Send before the visit', 'minpin'),
                storage: new OptionFieldStorage(EmailOptions::name($email->optionName, 'lead_hours')),
                default: $email->hours,
                help: $isAfter
                    ? __('24 hours is the same time the next day, 168 — a week later.', 'minpin')
                    : __('24 hours is the same time the day before, 48 — two days before.', 'minpin'),
                min: 1,
                max: ReminderTiming::MAX_HOURS,
                unit: __('hours', 'minpin'),
            ),
            new SettingField(
                key: $email->key . '_send_at',
                type: 'select',
                label: __('Time of day', 'minpin'),
                storage: new OptionFieldStorage(EmailOptions::name($email->optionName, 'send_at')),
                default: '',
                help: $isAfter
                    ? __('With a time here the email goes out at that time on the day it is due, or the day after if the visit is not over by then.', 'minpin')
                    : __('With a time here the email goes out at that time on the day it is due, or the day before if the visit has started by then.', 'minpin'),
                options: $times,
            ),
        ];
    }

    /** The "Cancel booking" button makes the tag needless, unless it is hidden. */
    private function cancelLinkHint(): ?string
    {
        return (new EmailDesignOption($this->options->get(...)))->get()['design_button_hidden']
            ? __('The Cancel booking button is hidden in the email design. To let customers cancel online, add {cancelation_details} to your text: it becomes the cancel link.', 'minpin')
            : null;
    }

    /** @return list<SettingSection> */
    private function designSections(string $buttonLabel): array
    {
        $align = [
            'left'   => __('Left', 'minpin'),
            'center' => __('Center', 'minpin'),
            'right'  => __('Right', 'minpin'),
        ];
        $size  = ['s' => 'S', 'm' => 'M', 'l' => 'L'];
        $fonts = [
            'helvetica' => 'Helvetica / Arial',
            'system'    => __('System font', 'minpin'),
            'georgia'   => __('Georgia (serif)', 'minpin'),
            'trebuchet' => 'Trebuchet MS',
            'verdana'   => 'Verdana',
        ];

        return [
            new SettingSection('design_style', __('Style', 'minpin'), null, [
                $this->design('design_style', __('Style', 'minpin'), [
                    'classic' => __('Classic', 'minpin'),
                    'calm'    => __('Calm', 'minpin'),
                    'blush'   => __('Blush', 'minpin'),
                    'studio'  => __('Studio', 'minpin'),
                ]),
                $this->design('design_order', __('Block order', 'minpin')),
            ]),
            new SettingSection('design_page', __('Page and fonts', 'minpin'), null, [
                $this->design('design_font', __('Text', 'minpin'), $fonts),
                $this->design(
                    'design_heading_font',
                    __('Headings', 'minpin'),
                    ['same' => __('Same as text', 'minpin')] + $fonts,
                    __('Only fonts every email app has. Web fonts often don’t load in email.', 'minpin'),
                ),
                $this->design(
                    'design_card_radius',
                    __('Corner rounding', 'minpin'),
                    help: __('Outlook on Windows shows square corners.', 'minpin'),
                ),
                $this->design(
                    'design_dark_mode',
                    __('When the reader uses dark mode', 'minpin'),
                    ['adapt' => __('Let the app adapt', 'minpin'), 'keep' => __('Keep my colors', 'minpin')],
                    __('Apple Mail and Outlook follow this. Gmail on phones re-colors emails its own way.', 'minpin'),
                ),
            ]),
            new SettingSection('design_logo', __('Logo', 'minpin'), null, [
                $this->design('design_logo_hidden', __('Hide', 'minpin')),
                $this->design('design_logo_id', __('Logo', 'minpin')),
                $this->design('design_logo_width', __('Width', 'minpin')),
                $this->design('design_logo_align', __('Alignment', 'minpin'), $align),
                $this->design('design_logo_placement', __('Place', 'minpin'), [
                    'page' => __('Above the email', 'minpin'),
                    'card' => __('Inside the email', 'minpin'),
                ]),
                $this->design('design_logo_link', __('Link to your site', 'minpin')),
            ]),
            new SettingSection('design_heading', __('Heading', 'minpin'), null, [
                $this->design('design_heading_hidden', __('Hide', 'minpin')),
                $this->design('design_heading_style', __('Look', 'minpin'), [
                    'band'  => __('Color band', 'minpin'),
                    'line'  => __('Accent line', 'minpin'),
                    'plain' => __('Plain', 'minpin'),
                ]),
                $this->design('design_heading_align', __('Alignment', 'minpin'), $align),
                $this->design('design_heading_size', __('Text size', 'minpin'), $size),
                $this->design('design_heading_padding', __('Space', 'minpin'), $size),
            ]),
            new SettingSection('design_text', __('Email text', 'minpin'), null, [
                $this->design('design_text_link_color', __('Link color', 'minpin')),
                $this->design('design_text_size', __('Text size', 'minpin')),
                $this->design('design_text_line_height', __('Line spacing', 'minpin'), [
                    'normal'  => __('Tight', 'minpin'),
                    'relaxed' => __('Airy', 'minpin'),
                ]),
            ]),
            new SettingSection('design_details', __('Booking details', 'minpin'), null, [
                $this->design('design_details_layout', __('Look', 'minpin'), [
                    'card' => __('Card', 'minpin'),
                    'list' => __('One line per service', 'minpin'),
                ]),
                $this->design('design_details_tint', __('Tinted card with an accent edge', 'minpin')),
                $this->design('design_details_rows', __('Rows', 'minpin')),
            ]),
            new SettingSection('design_button', __('Button', 'minpin'), null, [
                $this->design('design_button_hidden', __('Hide', 'minpin')),
                new SettingField(
                    key: 'design_button_label',
                    type: 'text',
                    label: __('Words', 'minpin'),
                    storage: new DesignKeyStorage(),
                    default: $buttonLabel,
                    maxLength: EmailDesign::BUTTON_LABEL_MAX_LENGTH,
                    allowEmpty: false,
                    plainText: true,
                ),
                $this->design('design_button_style', __('Look', 'minpin'), [
                    'filled'  => __('Filled', 'minpin'),
                    'outline' => __('Outline', 'minpin'),
                ]),
                $this->design('design_button_width', __('Width', 'minpin'), [
                    'auto' => __('Fit', 'minpin'),
                    'full' => __('Full', 'minpin'),
                ]),
                $this->design('design_button_align', __('Alignment', 'minpin'), $align),
                $this->design('design_button_color', __('Color', 'minpin')),
                $this->design('design_button_radius', __('Corner rounding', 'minpin')),
            ]),
            new SettingSection('design_divider', __('Divider', 'minpin'), null, [
                $this->design('design_divider_hidden', __('Hide', 'minpin')),
                $this->design('design_divider_color', __('Line color', 'minpin')),
                $this->design('design_divider_thickness', __('Thickness', 'minpin')),
                $this->design('design_divider_space', __('Space', 'minpin'), $size),
            ]),
            new SettingSection('design_footer', __('Footer', 'minpin'), null, [
                $this->design('design_footer_hidden', __('Hide', 'minpin')),
                $this->design('design_footer_color', __('Text color', 'minpin')),
                $this->design('design_footer_align', __('Alignment', 'minpin'), $align),
                $this->design('design_footer_placement', __('Place', 'minpin'), [
                    'page' => __('Below the email', 'minpin'),
                    'card' => __('Inside the email', 'minpin'),
                ]),
            ]),
        ];
    }

    /**
     * Type, limits and default come from EmailDesign, the source the renderer trusts.
     *
     * @param array<string, string> $labels of every choice of a select, in display order
     */
    private function design(string $key, string $label, array $labels = [], ?string $help = null): SettingField
    {
        $default = EmailDesign::DEFAULTS[$key];
        $items   = match ($key) {
            'design_order'        => EmailDesign::BLOCKS,
            'design_details_rows' => EmailDesign::DETAILS_ROWS,
            default               => null,
        };
        [$min, $max] = EmailDesign::RANGES[$key] ?? [null, null];

        return new SettingField(
            key: $key,
            type: match (true) {
                $labels !== []   => 'select',
                $items !== null  => 'list',
                $min !== null    => 'number',
                is_bool($default) => 'toggle',
                default          => 'color',
            },
            label: $label,
            storage: new DesignKeyStorage(),
            default: $default,
            help: $help,
            options: array_map(
                static fn (string $value, string $text): FieldOption => new FieldOption($value, $text),
                array_keys($labels),
                array_values($labels),
            ),
            min: $min,
            max: $max,
            unit: $min !== null && $key !== 'design_logo_id' ? 'px' : null,
            itemPattern: $items !== null ? '/^(?:' . implode('|', $items) . ')$/D' : null,
        );
    }

    /**
     * Labels follow the user's language, the texts that get sent follow the site's:
     * call it inside inSiteLocale().
     *
     * @param list<EmailDefinition> $emails
     * @return array<string, array{subject: string, heading: string, text: string}>
     */
    private function standardTexts(array $emails): array
    {
        $texts = new StandardEmailTexts();
        $out   = [];
        foreach ($emails as $email) {
            $out[$email->key] = $texts->of($email);
        }

        return $out;
    }

    /** @param 'subject'|'header'|'message' $kind */
    private function textStorage(EmailDefinition $email, string $kind): EmailTextStorage
    {
        return new EmailTextStorage(EmailOptions::name($email->optionName, $kind));
    }

    /** When the email goes out, in any confirmation mode. */
    private function flagHelp(string $key): ?string
    {
        return match ($key) {
            'customer_new_booking',
            'admin_new_booking'          => __('When a booking is confirmed as soon as it is made.', 'minpin'),
            'customer_pending_booking',
            'admin_pending_booking'      => __('When a new booking waits for your confirmation.', 'minpin'),
            'customer_approved_booking'  => __('When you confirm a booking that was waiting.', 'minpin'),
            'customer_approved_payment',
            'admin_approved_booking'     => __('When an online payment confirms a booking made in the booking form.', 'minpin'),
            EmailCatalog::CHANGED        => __('When the time, service, employee or place of a visit changes. A booking confirmed at the same moment gets only the email about that.', 'minpin'),
            'customer_cancelled_booking' => __('When a booking is cancelled — by you or with the customer’s cancel link.', 'minpin'),
            'admin_cancelled_booking'    => __('When a customer cancels with the link in their email.', 'minpin'),
            EmailCatalog::REMINDER,
            EmailCatalog::REMINDER_2,
            EmailCatalog::REMINDER_3     => __('Before a confirmed visit. Visits booked later than that get no reminder. Several visits on one day get one email.', 'minpin'),
            EmailCatalog::FOLLOW_UP      => __('Once for a booking, after its last visit. Not for cancelled bookings and customers who did not come.', 'minpin'),
            'employee_new_booking',
            'employee_changed_booking',
            'employee_cancelled_booking' => __('To the email address of the employee, only about their own visits. Without prices and contacts of the customer.', 'minpin'),
            EmailCatalog::ACCOUNT        => __('When a booking on your site creates an account for the customer. Turn accounts on in the booking settings.', 'minpin'),
            default                      => null,
        };
    }
}
