<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EncryptedKeyStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;
use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;
use MinPin\Modules\Appointment\Rest\Settings\SettingsEnvironmentInterface;
use MinPin\WordPress\Brand\Brand;

/**
 * "Google Calendar" settings, for a site administrator: the keys of the app in Google Cloud, what
 * Google learns about customers, the shared calendar, and who has connected theirs.
 */
final class CalendarSettingsHandler extends AbstractFieldGroupHandler
{
    public const GROUP = 'google_calendar';

    /** @param \Closure(): CalendarStatus $status */
    public function __construct(
        OptionStoreInterface $options,
        SettingsEnvironmentInterface $env,
        private readonly \Closure $status,
    ) {
        parent::__construct($options, $env);
    }

    public function groupId(): string
    {
        return self::GROUP;
    }

    public function readCap(?string $childId = null): ?string
    {
        return 'manage_options';
    }

    public function writeCap(?string $childId = null): string
    {
        return 'manage_options';
    }

    public function describe(): SettingsGroupDescriptor
    {
        return new SettingsGroupDescriptor(
            self::GROUP,
            __('Google Calendar', 'minpin'),
            __('Confirmed visits appear in the Google calendars of employees.', 'minpin'),
            false,
            [$this->keys(), $this->privacy(), ...$this->accounts()],
        );
    }

    protected function isStored(SettingField $field, mixed $sent, mixed $read): bool
    {
        return $field->storage instanceof EncryptedKeyStorage
            ? $field->storage->holds($this->options, (string) $sent)
            : parent::isStored($field, $sent, $read);
    }

    private function keys(): SettingSection
    {
        $isLent = GoogleClient::own() === null && GoogleClient::keys() !== null;

        return new SettingSection(
            'keys',
            __('Your app in Google Cloud', 'minpin'),
            $isLent
                ? __('The keys you entered for an add-on are used here too. Add the redirect address below to the same client in Google Cloud and turn on the Google Calendar API; nothing has to be entered.', 'minpin')
                : sprintf(/* translators: %s: name of the product. */ __('Google lets %s in through an app of your own. You set it up once, for all employees.', 'minpin'), Brand::name()),
            [
                self::key('google_client_id', __('Client ID', 'minpin'), GoogleClient::ID_OPTION, false),
                self::key('google_client_secret', __('Client secret', 'minpin'), GoogleClient::SECRET_OPTION, true),
            ],
            connect: [
                'steps'   => [
                    ['text' => __('Sign in to Google Cloud, create a project and fill in its name and your email. For the audience choose “External”; choose “Internal” if all employees have accounts in your Google Workspace.', 'minpin'), 'url' => 'https://console.cloud.google.com/auth/overview/create'],
                    ['text' => __('In the project, turn on the Google Calendar API:', 'minpin'), 'url' => 'https://console.cloud.google.com/apis/library/calendar-json.googleapis.com'],
                    ['text' => __('Create a client of the type “Web application” and add the redirect address below to it.', 'minpin'), 'url' => 'https://console.cloud.google.com/auth/clients'],
                    ['text' => __('With the audience “External”, publish the app (“In production”): in the “Testing” status Google ends every access after 7 days.', 'minpin'), 'url' => 'https://console.cloud.google.com/auth/audience'],
                    ['text' => __('Copy the client ID and the client secret here and save. Then each employee connects their calendar on their own page.', 'minpin'), 'url' => null],
                ],
                'address' => GoogleSignIn::redirectUrl(),
                'status'  => match (true) {
                    $isLent                         => __('The keys of the add-on are used.', 'minpin'),
                    GoogleClient::keys() !== null   => __('The keys are entered.', 'minpin'),
                    default                         => __('The keys are not entered yet.', 'minpin'),
                },
                'tone'    => GoogleClient::keys() === null ? 'neutral' : 'success',
                'button'  => null,
            ],
        );
    }

    private function privacy(): SettingSection
    {
        $toggle = static fn (string $key, string $label, string $option, bool $default, ?string $help = null): SettingField => new SettingField(
            key: $key,
            type: 'toggle',
            label: $label,
            storage: new OptionFieldStorage($option),
            default: $default,
            help: $help,
        );

        return new SettingSection(
            'privacy',
            __('What Google learns about customers', 'minpin'),
            __('The service, the time, the location and the number of the booking always go to the calendar. A change here also reaches the visits already sent.', 'minpin'),
            [
                $toggle('with_name', __('Customer’s name', 'minpin'), EventText::NAME_OPTION, true),
                $toggle('with_phone', __('Phone', 'minpin'), EventText::PHONE_OPTION, false),
                $toggle('with_email', __('Email', 'minpin'), EventText::EMAIL_OPTION, false, __('Everyone the calendar is shared with in Google sees this too.', 'minpin')),
            ],
        );
    }

    /** @return list<SettingSection> */
    private function accounts(): array
    {
        if (GoogleClient::keys() === null) {
            return [];
        }
        $state  = ($this->status)()->of(CalendarAccounts::SHARED);
        $isLive = $state['connected'] && !$state['reconnect'];

        return [
            new SettingSection(
                'shared',
                __('Shared calendar', 'minpin'),
                sprintf(/* translators: %s: name of the product. */ __('If you want one calendar with the visits of all employees, connect a Google account for it. %s adds a calendar of its own there and does not see the others.', 'minpin'), Brand::name()),
                [],
                check: $state['can_retry'] ? ['label' => __('Try again', 'minpin'), 'path' => '/google-calendar/employees/0/retry'] : null,
                connect: [
                    'steps'   => [],
                    'address' => '',
                    'status'  => ($state['email'] === '' ? '' : $state['email'] . '. ') . $state['status'],
                    'tone'    => $state['tone'] === 'info' ? 'neutral' : $state['tone'],
                    'button'  => $isLive
                        ? [
                            'label'   => __('Disconnect', 'minpin'),
                            'path'    => '/google-calendar/employees/0/disconnect',
                            'confirm' => sprintf(/* translators: %s: name of the product. */ __('The %s calendar with all its visits will be deleted in Google. Bookings stay as they are.', 'minpin'), Brand::name()),
                        ]
                        : ['label' => __('Connect Google', 'minpin'), 'path' => '/google-calendar/employees/0/connect', 'confirm' => null],
                ],
            ),
            new SettingSection(
                'employees',
                __('Employees’ calendars', 'minpin'),
                __('An employee connects a calendar on their own page in “Employees”; you can also do it there together with them.', 'minpin'),
                [],
                log: [
                    'path'    => '/google-calendar/accounts',
                    'columns' => [
                        'employee' => __('Employee', 'minpin'),
                        'status'   => __('Status', 'minpin'),
                        'busy'     => __('Busy time from Google', 'minpin'),
                    ],
                    'empty'   => __('Nobody has connected a calendar yet.', 'minpin'),
                ],
            ),
        ];
    }

    private static function key(string $key, string $label, string $option, bool $secret): SettingField
    {
        return new SettingField(
            key: $key,
            type: 'text',
            label: $label,
            storage: new EncryptedKeyStorage($option, $secret),
            default: '',
            maxLength: 200,
            plainText: true,
        );
    }
}
