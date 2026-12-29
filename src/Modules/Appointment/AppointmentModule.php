<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Modules\Appointment\Block\BookingBlockEditorData;
use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\AdminContributorInterface;
use MinPin\Core\Contracts\ModuleInterface;
use MinPin\Core\Database\DatabaseRequirements;
use MinPin\WordPress\Admin\BaseAdminContributor;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Emails\BookingEmails;
use MinPin\WordPress\Emails\CustomNotificationEvents;
use MinPin\WordPress\Emails\EmployeeEmails;
use MinPin\WordPress\Emails\BookingLookups;
use MinPin\WordPress\Emails\Design\WpEmailRenderEnvironment;
use MinPin\WordPress\Emails\DraftOptionsScope;
use MinPin\WordPress\Emails\EmailCatalog;
use MinPin\WordPress\Emails\EmailKit;
use MinPin\WordPress\Emails\SampleBooking;
use MinPin\WordPress\Emails\VisitTagValues;
use MinPin\Modules\Appointment\CustomerAccount\CustomerBookings;
use MinPin\Modules\Appointment\FormLayout\PrefillReconciler;
use MinPin\Modules\Appointment\FormLayout\PresetNormalizer;
use MinPin\Modules\Appointment\GoogleCalendar\CalendarCron;
use MinPin\Modules\Appointment\GoogleCalendar\CalendarSettingsHandler;
use MinPin\Modules\Appointment\GoogleCalendar\GoogleCalendar;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\Rest\RestControllerFactory;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ResponsePipeline;
use MinPin\Modules\Appointment\Schema\BookingsTableSchema;
use MinPin\Modules\Appointment\Schema\CouponsTableSchema;
use MinPin\Modules\Appointment\Schema\EmployeesTableSchema;
use MinPin\Modules\Appointment\Schema\FormPresetsTableSchema;
use MinPin\Modules\Appointment\Schema\LocationsTableSchema;
use MinPin\Modules\Appointment\Schema\ReservationsTableSchema;
use MinPin\Modules\Appointment\Schema\SchedulesTableSchema;
use MinPin\Modules\Appointment\Schema\ServiceCategoriesTableSchema;
use MinPin\Modules\Appointment\Schema\ServiceEmployeesTableSchema;
use MinPin\Modules\Appointment\Schema\ServicesTableSchema;
use MinPin\Modules\Appointment\Shortcode\AppointmentFormShortcode;
use MinPin\WordPress\Preferences\PreferencesController;
use MinPin\WordPress\Preferences\UserPreferencesRepository;
use MinPin\WordPress\Activity\ActivityEventsQuery;
use MinPin\WordPress\Activity\ActivityController;
use MinPin\WordPress\Activity\ActivityStateRepository;
use MinPin\WordPress\I18n\TextDomain;

class AppointmentModule extends BaseAdminContributor implements ModuleInterface
{
    private ?ServiceEmployeeRepository $seRepo = null;
    private ?ServiceRepository $serviceRepo = null;
    private ?EmployeeRepository $employeeRepo = null;
    private ?LocationRepository $locationRepo = null;
    private ?FormPresetRepository $formPresetRepo = null;

    /** Shared by the emails that are sent and the previews of the settings. */
    private readonly EmailKit $emails;

    private ?\MinPin\Modules\Appointment\Payments\OnlinePayments $onlinePayments = null;

    private readonly GoogleCalendar $googleCalendar;

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CustomerRepository $customerRepo,
        private readonly ActivityLogger $activityLogger,
        private readonly SettingsAdapter $settings,
        private readonly ResponsePipeline $responsePipeline,
        private readonly CapChecker $capChecker,
    ) {
        $this->emails = new EmailKit(
            $this->visitTagValues(),
            $this->bookingLookups(),
            new CustomerPages\EmailCancelLink($this->settings),
            new WpEmailRenderEnvironment(new \MinPin\Modules\Appointment\Rest\Settings\WpSettingsEnvironment()),
            $this->activityLogger,
        );
        $this->googleCalendar = new GoogleCalendar($this->dataStore, $this->activityLogger, $this->capChecker, $this->viewerScope(...));
    }

    public function getId(): string
    {
        return 'appointments';
    }

    public function getName(): string
    {
        return 'Appointments';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getTables(): array
    {
        return [
            new ServicesTableSchema(),
            new EmployeesTableSchema(),
            new LocationsTableSchema(),
            new ServiceCategoriesTableSchema(),
            new ServiceEmployeesTableSchema(),
            new SchedulesTableSchema(),
            new BookingsTableSchema(),
            new ReservationsTableSchema(),
            new FormPresetsTableSchema(),
            new CouponsTableSchema(),
            new \MinPin\Modules\Appointment\Schema\VisitRemindersTableSchema(),
            new \MinPin\Modules\Appointment\Schema\CalendarAccountsTableSchema(),
            new \MinPin\Modules\Appointment\Schema\CalendarEventsTableSchema(),
            new \MinPin\Modules\Appointment\Schema\CalendarBusyTableSchema(),
            new \MinPin\Modules\Appointment\Schema\ImportedRecordsTableSchema(),
        ];
    }

    public function getApiNamespace(): string
    {
        return 'minpin/v1';
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('init', [$this, 'registerFrontend']);
        add_action('admin_notices', [DatabaseRequirements::class, 'renderAdminNotice']);
        add_filter('block_categories_all', [$this, 'registerBlockCategories']);
        add_action('delete_user', [$this, 'unlinkDeletedUser']);

        // M5.5: ensure 429 responses from private API controllers carry Retry-After.
        $rateLimitFilter = new \MinPin\WordPress\Rest\RateLimitHeaderFilter();
        add_filter('rest_request_after_callbacks', [$rateLimitFilter, 'apply'], 10, 3);

        (new BookingEmails($this->emails->sender->send(...)))->register($this->eventDispatcher);
        (new EmployeeEmails($this->emails->sender->send(...), $this->employeeAddress(...)))->register($this->eventDispatcher);
        (new CustomNotificationEvents($this->emails->sender->send(...), $this->employeeAddress(...)))->register($this->eventDispatcher);

        // Cancelling by the link in emails and [minpin_customer_account].
        $this->registerCustomerPages();

        $this->onlinePayments()->register();

        // Emails before and after visits, and accounts of new customers.
        (new AppointmentCrons($this->dataStore, $this->eventDispatcher, $this->activityLogger, $this->settings, $this->emails->sender, $this->employeeAddress(...)))->register();

        $this->googleCalendar->register();

        // Who changed what: written around every changing API request, cleaned up daily.
        (new \MinPin\WordPress\Audit\AuditTrail(
            $this->dataStore,
            new \MinPin\WordPress\Rest\AuditPipelineStage($this->activityLogger),
        ))->register();
        (new \MinPin\WordPress\Audit\AuditLogCleanup())->register();
        (new \MinPin\WordPress\Maintenance\ExpiredRowsCleanup())->register();

        // Setting the site up from one file: for agents in WordPress and in the terminal.
        $setup = $this->siteSetup(...);
        (new Setup\SetupAbilities(new \MinPin\WordPress\Rest\CapChecker(), Rest\Setup\SetupController::CAP, $setup))->register();
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('minpin setup', new Setup\SetupCommand($setup));
        }

        // Export and erase of personal data in the tools of WordPress.
        (new \MinPin\WordPress\Privacy\PersonalDataTools(
            $this->customerRepo,
            $this->customerExporter(),
            $this->customerEraser(),
            $this->dataStore,
        ))->register();
    }

    private function siteSetup(): Setup\SiteSetup
    {
        $this->initRepositories();

        return new Setup\SiteSetup(
            store:      $this->dataStore,
            tx:         \MinPin\Plugin::instance()->transactionRunner(),
            locations:  $this->locationRepo,
            categories: new \MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository($this->dataStore),
            employees:  $this->employeeRepo,
            services:   $this->serviceRepo,
            links:      $this->seRepo,
            schedules:  new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
            presets:    $this->formPresetRepo,
            log:        $this->activityLogger,
            currency:   (new SettingsAdapter())->getCurrency(...),
            siteName:   wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
            timezone:   wp_timezone_string(),
        );
    }

    private function customerExporter(): \MinPin\Core\Customers\CustomerExportService
    {
        return new \MinPin\Core\Customers\CustomerExportService($this->dataStore);
    }

    private function customerEraser(): \MinPin\Core\Customers\CustomerEraseService
    {
        return new \MinPin\Core\Customers\CustomerEraseService($this->customerRepo, $this->dataStore, $this->activityLogger);
    }

    /** delete_user: the account link of a deleted WordPress user must not survive it. */
    public function unlinkDeletedUser(int $userId): void
    {
        $this->initRepositories();
        (new \MinPin\Modules\Appointment\Employees\EmployeeAccountLinkService(
            $this->employeeRepo,
            $this->activityLogger,
            \MinPin\Plugin::instance()->transactionRunner(),
        ))->unlinkUser($userId);
    }

    private function registerCustomerPages(): void
    {
        (new CustomerPages\CustomerPages(
            store:        $this->dataStore,
            events:       $this->eventDispatcher,
            activity:     $this->activityLogger,
            customers:    $this->customerRepo,
            settings:     $this->settings,
            transactions: static fn () => \MinPin\Plugin::instance()->transactionRunner(),
            payments:     static fn () => \MinPin\Plugin::instance()->paymentRepository(),
            findService:  $this->findService(...),
            findEmployee: $this->findEmployee(...),
            findLocation: $this->findLocation(...),
        ))->register();
    }

    /** Payments and coupons of the bookings emails are about; read when an email needs them. */
    private function bookingLookups(): BookingLookups
    {
        return new BookingLookups(
            netPaid: function (int $id): float {
                $currency = $this->settings->getCurrency();
                $bookings = new BookingRepository(
                    $this->dataStore,
                    $this->eventDispatcher,
                    new ReservationRepository($this->dataStore, $this->eventDispatcher, $currency),
                    $currency,
                );

                return (float) (new \MinPin\Core\Payments\PaymentAggregationService(
                    \MinPin\Plugin::instance()->paymentRepository(),
                    new \MinPin\Core\Payments\RefundRepositoryRefundSource(new \MinPin\Core\Payments\RefundRepository($this->dataStore)),
                    $bookings,
                ))->aggregate($id)->netPaid;
            },
            payments: static fn (int $id): array => array_values(\MinPin\Plugin::instance()->paymentRepository()->findByModuleBooking('appointment', $id)),
            paymentMethod: static function (string $gateway): string {
                $name = \MinPin\Plugin::instance()->gateways()->get($gateway)?->getName()
                    ?: get_option("minpin_{$gateway}_payment_gateway_title", '');

                return is_string($name) && $name !== '' ? $name : \MinPin\Modules\Appointment\Payments\Methods\PaymentMethods::nameOf($gateway);
            },
            couponCode: fn (int $id): string => (new \MinPin\Modules\Appointment\Repositories\CouponRepository($this->dataStore))->findById($id)?->code ?? '',
            instructions: static function (string $gateway): string {
                $method = \MinPin\Plugin::instance()->gateways()->get($gateway);

                return $method instanceof \MinPin\Core\Payments\OfflineGateway ? $method->instructions() : '';
            },
        );
    }

    private function visitTagValues(): VisitTagValues
    {
        return new VisitTagValues(
            $this->findService(...),
            $this->findEmployee(...),
            $this->findLocation(...),
            fn (int $id): string => (new \MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository($this->dataStore))->findById($id)?->name ?? '',
        );
    }

    private function findService(int $id): ?Service
    {
        $this->initRepositories();
        $found = $id > 0 ? $this->serviceRepo->findById($id) : null;

        return $found instanceof Service ? $found : null;
    }

    private function findEmployee(int $id): ?Employee
    {
        $this->initRepositories();
        $found = $id > 0 ? $this->employeeRepo->findById($id) : null;

        return $found instanceof Employee ? $found : null;
    }

    private function findLocation(int $id): ?Location
    {
        $this->initRepositories();
        $found = $id > 0 ? $this->locationRepo->findById($id) : null;

        return $found instanceof Location ? $found : null;
    }

    /** Values of the email tags, for add-ons that send their own messages about bookings. */
    public function emailTags(): \MinPin\WordPress\Emails\EmailTags
    {
        return $this->emails->tags;
    }

    /** The first published service, employee and location, in the order of the admin lists. */
    public function sampleBooking(): SampleBooking
    {
        $first = ['status' => 'published', 'orderby' => 'sort_order ASC', 'limit' => 1];

        return new SampleBooking(
            firstService: function () use ($first): ?Service {
                $this->initRepositories();
                return $this->serviceRepo->findAll($first)[0] ?? null;
            },
            firstEmployee: function () use ($first): ?Employee {
                $this->initRepositories();
                return $this->employeeRepo->findAll($first)[0] ?? null;
            },
            firstLocation: function () use ($first): ?Location {
                $this->initRepositories();
                return $this->locationRepo->findAll($first)[0] ?? null;
            },
            currency: $this->settings->getCurrency(...),
        );
    }

    private function onlinePayments(): \MinPin\Modules\Appointment\Payments\OnlinePayments
    {
        return $this->onlinePayments ??= new \MinPin\Modules\Appointment\Payments\OnlinePayments(
            \MinPin\Plugin::instance(),
            $this->settings,
        );
    }

    private function initRepositories(): void
    {
        if ($this->serviceRepo !== null) {
            return;
        }

        $currency = $this->settings->getCurrency();
        $this->seRepo = new ServiceEmployeeRepository($this->dataStore);
        $this->serviceRepo = new ServiceRepository($this->dataStore, $this->eventDispatcher, $this->seRepo, $currency);
        $this->employeeRepo = new EmployeeRepository($this->dataStore, $this->eventDispatcher, $this->seRepo);
        $this->locationRepo = new LocationRepository($this->dataStore, $this->eventDispatcher);
        $this->formPresetRepo = new FormPresetRepository($this->dataStore);
    }

    /** The text of a notification without HTML, for a channel that writes it when it sends. */
    public function notificationText(\MinPin\WordPress\Emails\Email $email): string
    {
        return $this->emails->texts->plain($email);
    }

    private function employeeAddress(int $employeeId): string
    {
        $this->initRepositories();

        return (string) $this->employeeRepo->findById($employeeId)?->getEmail();
    }

    private function viewerScope(): \MinPin\Modules\Appointment\Scope\CurrentUserBookingScope
    {
        $this->initRepositories();

        return new \MinPin\Modules\Appointment\Scope\CurrentUserBookingScope(
            capChecker: $this->capChecker,
            employees: $this->employeeRepo,
            schedules: new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
        );
    }

    public function registerRestRoutes(): void
    {
        $this->initRepositories();

        // All routes now served exclusively by API controllers below.

        // User preferences (standalone, not module-specific)
        (new PreferencesController(new UserPreferencesRepository()))->register_routes();

        // One resolver per request (capability spec D5). Lazy: resolved at first use, after REST auth.
        $bookingScope = $this->viewerScope();

        // Activity bell feed (standalone, not module-specific), read by the viewer's scope.
        (new ActivityController(
            new ActivityEventsQuery($this->dataStore),
            new ActivityStateRepository(),
            new UserPreferencesRepository(),
            scope: $bookingScope,
        ))->register_routes();

        (new \MinPin\WordPress\Audit\AuditLogController(
            new \MinPin\WordPress\Audit\AuditLogQuery($this->dataStore),
            $this->capChecker,
        ))->register_routes();

        $this->googleCalendar->controller()->register_routes();

        // API controllers
        $restFactory = new RestControllerFactory(
            pipeline: $this->responsePipeline,
            capChecker: $this->capChecker,
            bookingScope: $bookingScope,
        );
        $this->registerRestSlices($restFactory);
        foreach ($restFactory->build() as $restController) {
            $restController->register_routes();
        }
    }

    /**
     * @param array<int, array<string, string>> $categories
     * @return array<int, array<string, string>>
     */
    public function registerBlockCategories(array $categories): array
    {
        return array_merge($categories, [
            [
                'slug' => 'minpin',
                'title' => Brand::name(),
            ],
        ]);
    }

    public function registerFrontend(): void
    {
        $this->initRepositories();

        // Editor-only script: registers minpin/appointment-form with the block
        // editor (title/category/attributes come from block.json's server-side
        // metadata; this only supplies edit/save). Without it the block editor
        // never learns the block exists, so it can't appear in the inserter.
        wp_register_script(
            'minpin-appointment-form-preview',
            plugins_url('assets/js/blocks/appointment-form/preview.js', \MinPin\PLUGIN_FILE),
            ['wp-api-fetch', 'wp-element', 'wp-components', 'wp-i18n'],
            \MinPin\VERSION,
            true
        );
        wp_register_script(
            'minpin-appointment-form-editor',
            plugins_url('assets/js/blocks/appointment-form/editor.js', \MinPin\PLUGIN_FILE),
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'minpin-appointment-form-preview'],
            \MinPin\VERSION,
            true
        );
        TextDomain::forScript('minpin-appointment-form-preview');
        TextDomain::forScript('minpin-appointment-form-editor');

        // Option lists for the block's settings panel — computed only when the block
        // editor actually loads, never on front-end requests.
        $categories = new \MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository($this->dataStore);
        $editorData = new BookingBlockEditorData(
            $this->formPresetRepo,
            $this->serviceRepo,
            $this->employeeRepo,
            $this->locationRepo,
            $categories,
        );
        add_action('enqueue_block_editor_assets', static function () use ($editorData): void {
            wp_add_inline_script('minpin-appointment-form-editor', $editorData->inlineScript(), 'before');
        });

        wp_register_script_module(
            'minpin-appointment-form',
            plugins_url('assets/js/appointment-form/appointment-form.js', \MinPin\PLUGIN_FILE),
            [],
            \MinPin\VERSION
        );
        wp_register_style(
            'minpin-appointment-form',
            plugins_url('assets/js/appointment-form/appointment-form.css', \MinPin\PLUGIN_FILE),
            [],
            \MinPin\VERSION
        );
        $brandCss = Brand::current()->palette()->formCss();
        if ($brandCss !== '') {
            wp_add_inline_style('minpin-appointment-form', $brandCss);
        }

        $reconciler = new PrefillReconciler(
            $this->serviceRepo,
            $this->employeeRepo,
            $this->locationRepo,
            $categories,
        );

        $shortcode = new AppointmentFormShortcode(
            $this->formPresetRepo,
            $reconciler,
            $this->settings,
            $this->onlinePayments()->publicGateways(),
            $categories,
        );
        add_shortcode('minpin_appointment_form', [$shortcode, 'render']);

        register_block_type(__DIR__ . '/Block/appointment-form', [
            /* translators: %s: name of the product. */
            'title'           => sprintf(__('%s Appointment Form', 'minpin'), Brand::name()),
            'render_callback' => [$shortcode, 'render'],
            // The preview in the editor can show any look. Not in block.json: that list would win over this one.
            'editor_style_handles' => ['minpin-appointment-form', ...FormLayout\FormLooks::registerStyles()],
        ]);

        $bookingLink = new Catalog\BookingLink($this->settings);
        (new Catalog\CatalogBlocks(
            new Catalog\CatalogRenderer(new Catalog\CatalogQuery($this->dataStore), $bookingLink, $this->settings),
            $bookingLink,
            new Repositories\ServiceCategoryRepository($this->dataStore),
        ))->register();
    }

    public function activate(): void
    {
        $this->initRepositories();
        $this->formPresetRepo->seedDefaults();
        $this->googleCalendar->activate();

        // Spec D16: EmployeeBookingLock holds several named locks per connection.
        global $wpdb;
        if ($wpdb instanceof \wpdb) {
            DatabaseRequirements::recordActivationCheck($wpdb);
        }
    }

    public function deactivate(): void
    {
        AppointmentCrons::unschedule();
        CalendarCron::schedule(false);
        \MinPin\WordPress\Audit\AuditLogCleanup::unschedule();
        \MinPin\WordPress\Maintenance\ExpiredRowsCleanup::unschedule();
        \MinPin\Modules\Appointment\Payments\OnlinePayments::unschedule();
    }

    /** Whether another booking plugin was used on this site. */
    private function hasRecordsToImport(): bool
    {
        return (new Import\ImportSources($this->dataStore, new \DateTimeImmutable('now', new \DateTimeZone(wp_timezone_string()))))->here() !== [];
    }

    public function bookingExists(int $id): bool
    {
        return $this->dataStore->get('minpin_bookings', $id) !== null;
    }

    public function contributeRoutes(): array
    {
        $paymentsTab = current_user_can('manage_options') ? ['payments'] : [];
        $calendarTab = $paymentsTab !== [] ? [CalendarSettingsHandler::GROUP] : [];
        $teamTab     = $paymentsTab !== [] && current_user_can('promote_users') ? ['team'] : [];
        $addonsTab   = current_user_can('activate_plugins') ? ['addons'] : [];
        $importTab   = $paymentsTab !== [] && $this->hasRecordsToImport() ? ['import'] : [];

        $entries = [
            'services' => [
                'module' => 'services',
                'capability' => 'minpin_manage_services',
                'menu' => [
                    'label' => __('Services', 'minpin'),
                    'icon' => 'dashicons-tag',
                    'position' => 20,
                    'group' => 'catalog',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list', 'new', 'edit'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'employees' => [
                'module' => 'employees',
                'capability' => 'minpin_manage_employees',
                'menu' => [
                    'label' => __('Employees', 'minpin'),
                    'icon' => 'dashicons-groups',
                    'position' => 21,
                    'group' => 'catalog',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list', 'new', 'edit'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'locations' => [
                'module' => 'locations',
                'capability' => 'minpin_manage_locations',
                'menu' => [
                    'label' => __('Locations', 'minpin'),
                    'icon' => 'dashicons-location',
                    'position' => 22,
                    'group' => 'catalog',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list', 'new', 'edit'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'schedules' => [
                'module' => 'schedules',
                // A schedule belongs to an employee, and by spec §4 D2 the employee's
                // schedule rows are what define which locations they work at. Gating
                // schedules on the services umbrella was the same category error as C1.
                'capability' => 'minpin_manage_employees',
                'menu' => [
                    'label' => __('Schedules', 'minpin'),
                    'icon' => 'dashicons-calendar-alt',
                    'position' => 23,
                    'group' => 'catalog',
                ],
                'route' => [
                    'defaultView' => 'editor',
                    'supportedViews' => ['editor'],
                    'supportedTabs' => [],
                    'entityParam' => null,
                    'aliases' => [],
                ],
            ],
            'bookings' => [
                'module' => 'bookings',
                // 5b-3b §7.6: module-level gate is read; writes checked per-action inside feature.
                'capability' => 'minpin_read_bookings',
                'menu' => [
                    'label' => __('Bookings', 'minpin'),
                    'icon' => 'dashicons-calendar',
                    'position' => 10,
                    'group' => 'workspace',
                ],
                'route' => [
                    'defaultView' => 'list',
                    // The descriptor advertises the same views; keep in sync so
                    // createRuntime() view cross-check (bootstrap/createRuntime.ts) passes.
                    'supportedViews' => ['list', 'calendar', 'detail', 'new'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'customers' => [
                'module' => 'customers',
                'capability' => (new Scope\UnscopedSurfaceGate(new \MinPin\WordPress\Rest\CapChecker()))->customersCapability(),
                'menu' => [
                    'label' => __('Customers', 'minpin'),
                    'icon' => 'dashicons-id-alt',
                    'position' => 11,
                    'group' => 'workspace',
                ],
                'route' => [
                    'defaultView' => 'list',
                    // Task 9: adds the customer detail screen; keep in sync with
                    // web/features/customers/descriptor.ts (createRuntime() view cross-check).
                    'supportedViews' => ['list', 'detail'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'payments' => [
                'module' => 'payments',
                'capability' => (new Scope\UnscopedSurfaceGate(new \MinPin\WordPress\Rest\CapChecker()))->paymentsCapability(),
                'menu' => [
                    'label' => __('Payments', 'minpin'),
                    'icon' => 'dashicons-money-alt',
                    'position' => 12,
                    'group' => 'workspace',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list'],
                    'supportedTabs' => [],
                    'entityParam' => null,
                    'aliases' => [],
                ],
            ],
            'analytics' => [
                'module' => 'analytics',
                'capability' => 'minpin_view_dashboard',
                'menu' => [
                    'label' => __('Analytics', 'minpin'),
                    'icon' => 'dashicons-chart-bar',
                    'position' => 13,
                    'group' => 'workspace',
                ],
                'route' => [
                    'defaultView' => 'report',
                    'supportedViews' => ['report'],
                    'supportedTabs' => [],
                    'entityParam' => null,
                    'aliases' => [],
                ],
            ],
            'coupons' => [
                'module' => 'coupons',
                'capability' => 'minpin_manage_coupons',
                'menu' => [
                    'label' => __('Coupons', 'minpin'),
                    'icon' => 'dashicons-tickets-alt',
                    'position' => 24,
                    'group' => 'catalog',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list', 'new', 'edit'],
                    'supportedTabs' => [],
                    'entityParam' => 'id',
                    'aliases' => [],
                ],
            ],
            'settings' => [
                'module' => 'settings',
                'capability' => 'minpin_manage_settings',
                'menu' => [
                    'label' => __('Settings', 'minpin'),
                    'icon' => 'dashicons-admin-settings',
                    'position' => 90,
                    'group' => 'system',
                ],
                'route' => [
                    'defaultView' => 'list',
                    'supportedViews' => ['list'],
                    // Settings sections live in the address (`&tab=booking`)
                    // and appear in ⌘K as "Settings › <label>".
                    // "Payments", "Google Calendar" and "Team and access" are only for a site administrator, like their settings groups;
                    // "Add-ons" are for those who manage plugins.
                    'supportedTabs' => ['booking', 'emails', 'form', ...$paymentsTab, ...$calendarTab, ...$teamTab, ...$addonsTab, 'setup', ...$importTab, 'developer'],
                    // Only ever non-empty: an empty PHP array reaches JSON as `[]`.
                    'tabLabels' => [
                        'booking'   => _x('Booking', 'a section of the settings', 'minpin'),
                        // The outgoing side: emails to customers today, SMS once the
                        // gateway add-on lands. The bell and its screen are "Activity",
                        // so this name is free for what the owner sends out.
                        'emails'    => __('Notifications', 'minpin'),
                        'form'      => __('Booking form', 'minpin'),
                        ...($paymentsTab !== [] ? ['payments' => __('Payments', 'minpin')] : []),
                        ...($calendarTab !== [] ? [CalendarSettingsHandler::GROUP => __('Google Calendar', 'minpin')] : []),
                        ...($teamTab !== [] ? ['team' => __('Team and access', 'minpin')] : []),
                        ...($addonsTab !== [] ? ['addons' => __('Add-ons', 'minpin')] : []),
                        'setup'     => __('Set up with AI', 'minpin'),
                        ...($importTab !== [] ? ['import' => __('Move from another plugin', 'minpin')] : []),
                        'developer' => __('Developer', 'minpin'),
                    ],
                    'entityParam' => null,
                    'aliases' => [],
                ],
            ],
        ];

        foreach ($entries as $entry) {
            $this->validateRouteEntry($entry);
        }

        return $entries;
    }

    /**
     * Capability names the SPA boot map evaluates.
     *
     * Sourced from CapabilityRegistry so this list cannot drift from the set
     * actually granted.
     *
     * @return list<string>
     */
    public function contributeCapabilities(): array
    {
        return \MinPin\Core\Capabilities\CapabilityRegistry::declaredForBoot();
    }

    /** The questions of add-ons, for a new booking. */
    public function contributeBootPayload(\MinPin\Core\Contracts\AdminContext $ctx): array
    {
        return ['formFields' => (new FormFields\FormFields())->toArray()];
    }

    public function contributeAssetDeps(): array
    {
        return []; // Module bundle is not separate from the core admin-spa bundle
    }

    /**
     * Public summary of appointment settings for the admin boot payload.
     * Exposes only public-safe fields — no raw adapter in Plugin.php.
     *
     * @return array<string, mixed>
     */
    public function getAdminSettingsSummary(): array
    {
        return [
            'currency'          => $this->settings->getCurrency() ?? 'USD',
            'currencySymbol'    => $this->settings->getCurrencySymbol(),
            'currencyPosition'  => $this->settings->getCurrencyPosition(),
            'decimalSeparator'  => $this->settings->getDecimalSeparator(),
            'thousandSeparator' => $this->settings->getThousandSeparator(),
            'decimals'          => $this->settings->getDecimalsCount(),
            'dateFormat'        => \function_exists('get_option') ? (string) \get_option('date_format', 'Y-m-d') : 'Y-m-d',
            'timeFormat'        => \function_exists('get_option') ? (string) \get_option('time_format', 'H:i') : 'H:i',
            // 0 = Sunday, as in Settings › General.
            'startOfWeek'       => \function_exists('get_option') ? (int) \get_option('start_of_week', 1) : 1,
            'confirmationMode'  => $this->settings->getConfirmationMode()->value,
            'paymentMethods'    => \MinPin\Modules\Appointment\Payments\Methods\PaymentMethods::names(),
        ];
    }

    public function registerRestSlices(RestControllerFactory $factory): void
    {
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\CustomersController {
            $store      = $this->dataStore;
            $innerRepo  = $this->customerRepo;
            $repo     = new \MinPin\Core\Customers\CustomerDirectory($innerRepo, $store);

            $matchService = new \MinPin\Core\Identity\CustomerMatchService(
                new \MinPin\Core\Identity\EmailNormalizer(),
                new \MinPin\Core\Identity\PhoneNormalizer(),
                static fn (?string $email): ?int => $email !== null
                    ? ($innerRepo->findByEmail($email)?->getId())
                    : null,
                static fn (?string $phone): ?int => $phone !== null
                    ? ($innerRepo->findByPhone($phone)?->getId())
                    : null,
            );

            $hardDelete = new \MinPin\Core\Customers\CustomerHardDeleteService(
                $innerRepo, $store, $this->activityLogger,
            );

            // Unscoped on purpose: for manage_customers, which no scoped role holds — Task 25. A branch
            // manager reads through ScopedCustomerRepository and the scope passed below.
            // Spec F47: booking counters for the customer list and item — one bookings read
            // plus one PaymentAggregationService::aggregateMany() per response.
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $store, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $store, $this->eventDispatcher, $reservationRepo, $currency,
            );
            $statsService = new \MinPin\Core\Customers\CustomerStatsService(
                $store,
                new \MinPin\Core\Payments\PaymentAggregationService(
                    \MinPin\Plugin::instance()->paymentRepository(),
                    new \MinPin\Core\Payments\RefundRepositoryRefundSource(
                        new \MinPin\Core\Payments\RefundRepository($store),
                    ),
                    $bookingRepo,
                ),
            );

            return new \MinPin\Modules\Appointment\Rest\CustomersController(
                repo: $repo,
                serializer: new \MinPin\Modules\Appointment\Rest\CustomersSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
                innerRepo: $innerRepo,
                matchService: $matchService,
                eraseService: $this->customerEraser(),
                hardDeleteService: $hardDelete,
                exportService: $this->customerExporter(),
                statsService: $statsService,
                scope: $f->bookingScope(),
                scopedCustomers: new \MinPin\Modules\Appointment\Customers\ScopedCustomerRepository($store),
                upcomingContacts: new \MinPin\Modules\Appointment\Customers\UpcomingContacts($bookingRepo),
            );
        });

        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\ServicesController {
            $this->initRepositories();
            return new \MinPin\Modules\Appointment\Rest\ServicesController(
                repo: $this->serviceRepo,
                seRepo: $this->seRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\ServicesSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
                currency: $this->settings->getCurrency(),
                categories: new \MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository($this->dataStore),
            );
        });

        $factory->addBuilder(fn (RestControllerFactory $f) => new \MinPin\Modules\Appointment\Rest\ServiceCategoriesController(
            repo: new \MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository($this->dataStore),
            pipeline: $f->pipeline(),
            capChecker: $f->capChecker(),
        ));

        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\EmployeesController {
            $this->initRepositories();
            return new \MinPin\Modules\Appointment\Rest\EmployeesController(
                repo: $this->employeeRepo,
                seRepo: $this->seRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\EmployeesSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
                accountLinks: new \MinPin\Modules\Appointment\Employees\EmployeeAccountLinkService(
                    $this->employeeRepo,
                    $this->activityLogger,
                    \MinPin\Plugin::instance()->transactionRunner(),
                ),
                scope: $f->bookingScope(),
                schedules: new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                linkable: new \MinPin\Modules\Appointment\Employees\LinkableAccounts(new Team\SiteUsers(), $this->employeeRepo),
            );
        });

        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\LocationsController {
            $this->initRepositories();
            return new \MinPin\Modules\Appointment\Rest\LocationsController(
                repo: $this->locationRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\LocationsSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
            );
        });

        // Admin CRUD for coupons (minpin/v1/coupons)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\CouponsController {
            $adapter = new \MinPin\Modules\Appointment\Repositories\CouponRepository($this->dataStore);
            $repo    = new \MinPin\Core\Coupons\CouponDirectory($adapter);
            return new \MinPin\Modules\Appointment\Rest\CouponsController(
                repo: $repo,
                serializer: new \MinPin\Modules\Appointment\Rest\CouponsSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
            );
        });

        // Public validate endpoint (minpin/v1/coupons/validate)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\CouponsValidateController {
            $adapter = new \MinPin\Modules\Appointment\Repositories\CouponRepository($this->dataStore);
            $repo    = new \MinPin\Core\Coupons\CouponDirectory($adapter);
            $plugin  = \MinPin\Plugin::instance();
            return new \MinPin\Modules\Appointment\Rest\CouponsValidateController(
                validationService: new \MinPin\Core\Coupons\CouponValidationService($repo),
                rateLimiter: $plugin->rateLimiter(),
                idempotencyStore: $plugin->idempotencyStore(),
                ipResolver: $plugin->clientIpResolver(),
                trustedProxies: $plugin->trustedProxies(),
            );
        });

        // Form presets (minpin/v1/form_presets)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\FormPresetsController {
            $this->initRepositories();
            return new \MinPin\Modules\Appointment\Rest\FormPresetsController(
                repo: $this->formPresetRepo,
                normalizer: new \MinPin\Modules\Appointment\FormLayout\PresetNormalizer(),
                serializer: new \MinPin\Modules\Appointment\Rest\FormPresetsSerializer(),
                collectionParams: new \MinPin\WordPress\Rest\CollectionParams(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
            );
        });

        // Schedules (minpin/v1/schedules) — a save replaces the whole week
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\SchedulesController {
            $scheduleRepo = new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore);
            return new \MinPin\Modules\Appointment\Rest\SchedulesController(
                repo: $scheduleRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\SchedulesSerializer(),
                scope: $f->bookingScope(),
            );
        });

        // Days off and special hours by date (minpin/v1/schedules/exceptions)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\ScheduleExceptionsController {
            $this->initRepositories();
            return new \MinPin\Modules\Appointment\Rest\ScheduleExceptionsController(
                repo: new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                serializer: new \MinPin\Modules\Appointment\Rest\SchedulesSerializer(),
                conflicts: new \MinPin\Modules\Appointment\Schedule\ScheduleConflicts(
                    // Unscoped on purpose: every visit is counted, and ScheduleConflicts hides who comes.
                    new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                        $this->dataStore, $this->eventDispatcher, $this->settings->getCurrency(),
                    ),
                    new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                        $this->serviceRepo, $this->employeeRepo, $this->locationRepo, $this->customerRepo,
                    ),
                ),
                scope: $f->bookingScope(),
            );
        });

        // Bookings (minpin/v1/bookings) — full CRUD incl. POST/PUT/DELETE
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Bookings\BookingsController {
            $currency       = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo    = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );

            $plugin          = \MinPin\Plugin::instance();
            $paymentRepo     = $plugin->paymentRepository();
            $refundRepo      = new \MinPin\Core\Payments\RefundRepository($this->dataStore);
            $refundSource    = new \MinPin\Core\Payments\RefundRepositoryRefundSource($refundRepo);
            $agg             = new \MinPin\Core\Payments\PaymentAggregationService(
                $paymentRepo, $refundSource, $bookingRepo,
            );

            $reservationSerializer = new \MinPin\Modules\Appointment\Rest\Reservations\ReservationSerializer();
            $bookingsSerializer    = new \MinPin\Modules\Appointment\Rest\Bookings\BookingsSerializer(
                $reservationSerializer, $agg,
            );

            // BookingWritePipeline — wired for M5 POST/PUT/DELETE mutations.
            // Shares the request's TransactionRunner: incrementUsage() refuses to run outside
            // the transaction the pipeline opened.
            $couponAdapter   = new \MinPin\Modules\Appointment\Repositories\CouponRepository($this->dataStore, $plugin->transactionRunner());
            $priceCalc       = new \MinPin\Modules\Appointment\PriceCalculator($this->seRepo, $couponAdapter, $this->settings);
            $this->initRepositories();
            $scheduleRepo    = new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore);
            $availability    = new \MinPin\Modules\Appointment\AvailabilityCalculator(
                $scheduleRepo, $this->googleCalendar->blockingReservations($this->eventDispatcher, $currency), $this->serviceRepo, $this->seRepo, $this->settings,
            );

            // Local capture: a `static` closure has no bound $this, so the lookups below
            // must reference this local variable rather than $this->customerRepo directly.
            $customerRepo = $this->customerRepo;
            $matchService = new \MinPin\Core\Identity\CustomerMatchService(
                new \MinPin\Core\Identity\EmailNormalizer(),
                new \MinPin\Core\Identity\PhoneNormalizer(),
                static fn (?string $email): ?int => $email !== null
                    ? ($customerRepo->findByEmail($email)?->getId())
                    : null,
                static fn (?string $phone): ?int => $phone !== null
                    ? ($customerRepo->findByPhone($phone)?->getId())
                    : null,
            );

            global $wpdb;
            $writePipeline = new \MinPin\Modules\Appointment\BookingService\BookingWritePipeline(
                bookings: $bookingRepo,
                reservations: $reservationRepo,
                customerMatch: $matchService,
                coupons: $couponAdapter,
                pricing: $priceCalc,
                availability: $availability,
                differ: new \MinPin\Modules\Appointment\BookingService\ReservationDiffer(),
                fsm: new \MinPin\Modules\Appointment\BookingService\BookingFsmValidator(),
                couponLocker: new \MinPin\Modules\Appointment\BookingService\BookingCouponLocker(),
                events: $this->eventDispatcher,
                log: $this->activityLogger,
                idempotency: $plugin->idempotencyStore(),
                rateLimiter: $plugin->rateLimiter(),
                ips: $plugin->clientIpResolver(),
                wpdb: $wpdb,
                paymentAgg: $agg,
                customerRepo: $this->customerRepo,
                serviceRepo: $this->serviceRepo,
                dstValidator: new \MinPin\Modules\Appointment\BookingService\DstValidator(),
                trustedProxies: $plugin->trustedProxies(),
                tx: $plugin->transactionRunner(),
                employeeLocks: new \MinPin\Modules\Appointment\BookingService\EmployeeBookingLock($wpdb, $plugin->transactionRunner()),
                lockPlanner: new \MinPin\Modules\Appointment\BookingService\EmployeeLockPlanner(),
                // Same calculator, no explicit zone: SlotMatcher and AvailabilityCalculator
                // must read the same site timezone (both fall back to wp_timezone_string()).
                slots: new \MinPin\Modules\Appointment\BookingService\SlotMatcher($availability, $this->serviceRepo),
                // No explicit zone, like SlotMatcher and AvailabilityCalculator: all three read
                // wp_timezone_string(), so stored local values match the slots that were offered.
                reservationTimes: new \MinPin\Modules\Appointment\BookingService\ReservationTimes(),
                // Staff writes stay inside the viewer's scope (capability spec D5, M4–M5 plan Task 18).
                scope: $f->bookingScope(),
                beforeLocks: $this->googleCalendar->busy()->refresh(...),
            );

            $labelResolver = new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                $this->serviceRepo,
                $this->employeeRepo,
                $this->locationRepo,
                $this->customerRepo,
            );

            return new \MinPin\Modules\Appointment\Rest\Bookings\BookingsController(
                // Staff reads only; the pipeline authorizes rows itself. $agg, the
                // write pipeline and the availability calculator keep the unscoped $bookingRepo
                // and $reservationRepo for integrity reads.
                repo: $bookingRepo->withScope($f->bookingScope()),
                serializer: $bookingsSerializer,
                filterBuilder: new \MinPin\Modules\Appointment\Rest\Bookings\BookingFilterBuilder(),
                agg: $agg,
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
                // Embed providers: wire customer embed so _embed=true is processed.
                // CustomerRepository::findByIds is now implemented (SHOULD FIX 2, M4-R2).
                // @see BLOCKER 7 — M4 round-1 fix
                // @see SHOULD FIX 2 — M4 round-2 fix (real batch fetch)
                embedProviders: [
                    new \MinPin\Modules\Appointment\Rest\Bookings\BookingCustomerEmbedProvider(
                        customerRepo: $this->customerRepo,
                    ),
                ],
                // Reservation repo for batch-loading reservations in list path.
                // Eliminates N+1: one findAllByBookingIds() call per list request.
                // @see SHOULD FIX 1 — M4 round-1 fix
                reservationRepo: $reservationRepo,
                // Write pipeline for POST/PUT/DELETE mutations.
                writePipeline: $writePipeline,
                // Event dispatcher for the post-commit booking.deleted event (BLOCKER 5 fix).
                eventDispatcher: $this->eventDispatcher,
                // Slice 1: resolve reservation service/employee/location names inline.
                labelResolver: $labelResolver,
                // Hard delete runs in the request's single transaction owner.
                tx: $plugin->transactionRunner(),
                // Spec F45: profile names for bookings whose customer snapshot is empty.
                customerRepo: $this->customerRepo,
                // Spec F46: GET /bookings/{id} carries payments[] and refunds[].
                paymentRepo: $paymentRepo,
                refundRepo: $refundRepo,
                gateways: $plugin->gateways(),
                history: new \MinPin\Modules\Appointment\Rest\Bookings\BookingHistory($this->dataStore, $plugin->activityLogger()),
            );
        });

        // Emails of one booking (minpin/v1/bookings/{id}/emails, …/resend-confirmation)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Bookings\BookingEmailsController {
            $currency = $this->settings->getCurrency();
            $bookings = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore,
                $this->eventDispatcher,
                new \MinPin\Modules\Appointment\Repositories\ReservationRepository($this->dataStore, $this->eventDispatcher, $currency),
                $currency,
            );

            return new \MinPin\Modules\Appointment\Rest\Bookings\BookingEmailsController(
                bookings: $bookings->withScope($f->bookingScope()),
                report: new Reminders\BookingEmailsReport(
                    $this->activityLogger,
                    $this->dataStore,
                    new Reminders\VisitReminders($this->dataStore),
                    (new Reminders\TimedEmails($this->emails->sender))->on(...),
                    static fn (): \DateTimeImmutable => new \DateTimeImmutable('now'),
                    $this->employeeAddress(...),
                ),
                send: $this->emails->sender->send(...),
                capChecker: $f->capChecker(),
                rateLimiter: \MinPin\Plugin::instance()->rateLimiter(),
            );
        });

        // Reservations (minpin/v1/reservations) — read-only top-level endpoint
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Reservations\ReservationsController {
            $this->initRepositories();
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo     = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );

            $labelResolver = new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                $this->serviceRepo,
                $this->employeeRepo,
                $this->locationRepo,
                $this->customerRepo,
            );

            return new \MinPin\Modules\Appointment\Rest\Reservations\ReservationsController(
                // Reservation-level scope on native columns (capability spec D5, decision 4).
                repo: $reservationRepo->withScope($f->bookingScope()),
                serializer: new \MinPin\Modules\Appointment\Rest\Reservations\ReservationSerializer(),
                filterBuilder: new \MinPin\Modules\Appointment\Rest\Reservations\ReservationFilterBuilder(),
                pipeline: $f->pipeline(),
                capChecker: $f->capChecker(),
                // Embed providers: wire booking (parent) embed so _embed=true is processed.
                // BookingRepository::findByIds is now implemented (SHOULD FIX 2, M4-R2).
                // @see BLOCKER 7 — M4 round-1 fix
                // @see SHOULD FIX 2 — M4 round-2 fix (real batch fetch)
                embedProviders: [
                    new \MinPin\Modules\Appointment\Rest\Reservations\ReservationBookingEmbedProvider(
                        bookingRepo: $bookingRepo->withScope($f->bookingScope()),
                    ),
                ],
                // Slice 1: resolve reservation service/employee/location names inline.
                labelResolver: $labelResolver,
            );
        });

        // Calendar (minpin/v1/calendar) — light rows of the visits in a range of days
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Calendar\CalendarController {
            $this->initRepositories();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $this->settings->getCurrency(),
            );

            return new \MinPin\Modules\Appointment\Rest\Calendar\CalendarController(
                calendar: new \MinPin\Modules\Appointment\Support\CalendarService(
                    reservations: $reservationRepo->withScope($f->bookingScope()),
                    schedules: new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                    employees: $this->employeeRepo,
                    labels: new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                        $this->serviceRepo,
                        $this->employeeRepo,
                        $this->locationRepo,
                        $this->customerRepo,
                    ),
                    siteTimezone: new \DateTimeZone(\MinPin\WordPress\Admin\SiteTimezone::name()),
                    scope: $f->bookingScope(),
                ),
                capChecker: $f->capChecker(),
            );
        });

        // Reports (minpin/v1/reports/overview) — admin dashboard singleton endpoint
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Reports\ReportsController {
            $this->initRepositories();
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );

            $plugin       = \MinPin\Plugin::instance();
            $refundRepo   = new \MinPin\Core\Payments\RefundRepository($this->dataStore);
            $refundSource = new \MinPin\Core\Payments\RefundRepositoryRefundSource($refundRepo);
            $paymentAgg   = new \MinPin\Core\Payments\PaymentAggregationService(
                $plugin->paymentRepository(),
                $refundSource,
                $bookingRepo,
            );

            $labelResolver = new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                $this->serviceRepo,
                $this->employeeRepo,
                $this->locationRepo,
                $this->customerRepo,
            );

            $timezoneName = \MinPin\WordPress\Admin\SiteTimezone::name();

            $revenue = new \MinPin\Modules\Appointment\Reports\RevenueByDay(
                new \MinPin\Modules\Appointment\Reports\AnalyticsQuery($this->dataStore),
                $f->bookingScope(),
            );

            return new \MinPin\Modules\Appointment\Rest\Reports\ReportsController(
                overview: new \MinPin\Modules\Appointment\Support\OverviewReportService(
                    dataStore: $this->dataStore,
                    // Scoped views (capability spec D5); PaymentAggregationService keeps the unscoped
                    // $bookingRepo — it only totals the ids it is handed.
                    bookings: $bookingRepo->withScope($f->bookingScope()),
                    reservations: $reservationRepo->withScope($f->bookingScope()),
                    revenue: $revenue,
                    money: new \MinPin\Modules\Appointment\Support\MoneyFormatter($this->settings),
                    labels: $labelResolver,
                    siteTimezone: new \DateTimeZone($timezoneName),
                    scope: $f->bookingScope(),
                ),
                capChecker: $f->capChecker(),
                board: new \MinPin\Modules\Appointment\Support\OverviewBoardService(
                    bookings: $bookingRepo->withScope($f->bookingScope()),
                    reservations: $reservationRepo->withScope($f->bookingScope()),
                    payments: $paymentAgg,
                    revenue: $revenue,
                    money: new \MinPin\Modules\Appointment\Support\MoneyFormatter($this->settings),
                    labels: $labelResolver,
                    schedules: new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                    employees: $this->employeeRepo,
                    services: $this->serviceRepo,
                    customers: $this->customerRepo,
                    siteTimezone: new \DateTimeZone($timezoneName),
                    scope: $f->bookingScope(),
                    formPlaced: \MinPin\Modules\Appointment\Support\PublishedFormCheck::isPlaced(...),
                    links: new \MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository($this->dataStore),
                ),
            );
        });

        // Analytics (minpin/v1/reports/analytics)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Reports\AnalyticsController {
            $this->initRepositories();

            return new \MinPin\Modules\Appointment\Rest\Reports\AnalyticsController(
                report: new \MinPin\Modules\Appointment\Reports\AnalyticsReport(
                    new \MinPin\Modules\Appointment\Reports\AnalyticsQuery($this->dataStore),
                    new \MinPin\Modules\Appointment\Reports\WorkingTime(
                        new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                    ),
                    new \MinPin\Modules\Appointment\Support\EntityLabelResolver(
                        $this->serviceRepo,
                        $this->employeeRepo,
                        $this->locationRepo,
                        $this->customerRepo,
                    ),
                ),
                capChecker: $f->capChecker(),
                siteTimezone: new \DateTimeZone(\MinPin\WordPress\Admin\SiteTimezone::name()),
                weekStart: (int) get_option('start_of_week', 1),
                scope: $f->bookingScope(),
            );
        });

        // Availability (minpin/v1/availability) — flat slot shape per spec §6, DST-safe
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Availability\AvailabilityController {
            // Unscoped on purpose: anonymous; scoping availability would show a colleague's busy slot as free.
            $this->initRepositories();
            $currency        = $this->settings->getCurrency();
            $scheduleRepo    = new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore);
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $availability = new \MinPin\Modules\Appointment\AvailabilityCalculator(
                $scheduleRepo, $this->googleCalendar->blockingReservations($this->eventDispatcher, $currency), $this->serviceRepo, $this->seRepo, $this->settings,
            );
            $plugin = \MinPin\Plugin::instance();
            return new \MinPin\Modules\Appointment\Rest\Availability\AvailabilityController(
                calculator: $availability,
                serviceRepo: $this->serviceRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\Availability\AvailabilitySerializer(),
                rateLimiter: $plugin->rateLimiter(),
                ipResolver: $plugin->clientIpResolver(),
                trustedProxies: $plugin->trustedProxies(),
                employeeRepo: $this->employeeRepo,
            );
        });

        // Employee-locations (minpin/v1/employee-locations) — public, derived from
        // schedule rows, so the public form can cross-filter employee/location pickers
        // without reaching the admin-only /schedules endpoint.
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\EmployeeLocationsController {
            $this->initRepositories();
            $scheduleRepo = new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore);
            return new \MinPin\Modules\Appointment\Rest\EmployeeLocationsController(
                employeeRepo: $this->employeeRepo,
                scheduleRepo: $scheduleRepo,
                seRepo: $this->seRepo,
                capChecker: $f->capChecker(),
            );
        });

        // Public uid routes (minpin/v1/bookings/public/{uid}) — no auth, HMAC-gated
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Bookings\PublicUidController {
            // Unscoped on purpose: public token (HMAC / booking uid, capability spec D12).
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );
            $plugin = \MinPin\Plugin::instance();
            return new \MinPin\Modules\Appointment\Rest\Bookings\PublicUidController(
                repo:        $bookingRepo,
                hmac:        $plugin->hmacTokenIssuer(),
                rateLimiter: $plugin->rateLimiter(),
                ipResolver:  $plugin->clientIpResolver(),
                trustedProxies: $plugin->trustedProxies(),
                payability:  $this->onlinePayments()->payability(),
                payments:    $plugin->paymentRepository(),
            );
        });

        // Public booking creation (minpin/v1/bookings/public) — no auth, own rate limits +
        // honeypot, delegates to BookingWritePipeline with BookingWriteActor::publicCustomer()
        //. NOTE: $f->pipeline() returns ResponsePipeline (field gate/embed/trim), not the
        // write pipeline PublicBookingsController needs — a BookingWritePipeline is built here
        // the same way the Bookings builder above builds its own, since builders don't share
        // instances with each other.
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Bookings\PublicBookingsController {
            // Unscoped on purpose: anonymous public booking form (capability spec D12).
            $this->initRepositories();
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );

            $plugin       = \MinPin\Plugin::instance();
            $paymentRepo  = $plugin->paymentRepository();
            $refundRepo   = new \MinPin\Core\Payments\RefundRepository($this->dataStore);
            $refundSource = new \MinPin\Core\Payments\RefundRepositoryRefundSource($refundRepo);
            $agg          = new \MinPin\Core\Payments\PaymentAggregationService(
                $paymentRepo, $refundSource, $bookingRepo,
            );

            $couponAdapter = new \MinPin\Modules\Appointment\Repositories\CouponRepository($this->dataStore, $plugin->transactionRunner());
            $priceCalc     = new \MinPin\Modules\Appointment\PriceCalculator($this->seRepo, $couponAdapter, $this->settings);
            $scheduleRepo  = new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore);
            $availability  = new \MinPin\Modules\Appointment\AvailabilityCalculator(
                $scheduleRepo, $this->googleCalendar->blockingReservations($this->eventDispatcher, $currency), $this->serviceRepo, $this->seRepo, $this->settings,
            );

            // Local capture: a `static` closure has no bound $this, so the lookups below
            // must reference this local variable rather than $this->customerRepo directly.
            $customerRepo = $this->customerRepo;
            $matchService = new \MinPin\Core\Identity\CustomerMatchService(
                new \MinPin\Core\Identity\EmailNormalizer(),
                new \MinPin\Core\Identity\PhoneNormalizer(),
                static fn (?string $email): ?int => $email !== null
                    ? ($customerRepo->findByEmail($email)?->getId())
                    : null,
                static fn (?string $phone): ?int => $phone !== null
                    ? ($customerRepo->findByPhone($phone)?->getId())
                    : null,
            );

            global $wpdb;
            $writePipeline = new \MinPin\Modules\Appointment\BookingService\BookingWritePipeline(
                bookings: $bookingRepo,
                reservations: $reservationRepo,
                customerMatch: $matchService,
                coupons: $couponAdapter,
                pricing: $priceCalc,
                availability: $availability,
                differ: new \MinPin\Modules\Appointment\BookingService\ReservationDiffer(),
                fsm: new \MinPin\Modules\Appointment\BookingService\BookingFsmValidator(),
                couponLocker: new \MinPin\Modules\Appointment\BookingService\BookingCouponLocker(),
                events: $this->eventDispatcher,
                log: $this->activityLogger,
                idempotency: $plugin->idempotencyStore(),
                rateLimiter: $plugin->rateLimiter(),
                ips: $plugin->clientIpResolver(),
                wpdb: $wpdb,
                paymentAgg: $agg,
                customerRepo: $this->customerRepo,
                serviceRepo: $this->serviceRepo,
                dstValidator: new \MinPin\Modules\Appointment\BookingService\DstValidator(),
                trustedProxies: $plugin->trustedProxies(),
                tx: $plugin->transactionRunner(),
                employeeLocks: new \MinPin\Modules\Appointment\BookingService\EmployeeBookingLock($wpdb, $plugin->transactionRunner()),
                lockPlanner: new \MinPin\Modules\Appointment\BookingService\EmployeeLockPlanner(),
                // Same calculator, no explicit zone: SlotMatcher and AvailabilityCalculator
                // must read the same site timezone (both fall back to wp_timezone_string()).
                slots: new \MinPin\Modules\Appointment\BookingService\SlotMatcher($availability, $this->serviceRepo),
                // No explicit zone, like SlotMatcher and AvailabilityCalculator: all three read
                // wp_timezone_string(), so stored local values match the slots that were offered.
                reservationTimes: new \MinPin\Modules\Appointment\BookingService\ReservationTimes(),
                // scope: public actor — authorized by token/route, never by staff scope.
                publicStatusPolicy: new \MinPin\Modules\Appointment\BookingService\PublicBookingStatusPolicy($this->settings, $this->onlinePayments()->publicGateways()),
                beforeLocks: $this->googleCalendar->busy()->refresh(...),
                openVisits: new \MinPin\Modules\Appointment\BookingService\OpenVisitLimit($wpdb, $this->settings),
            );

            return new \MinPin\Modules\Appointment\Rest\Bookings\PublicBookingsController(
                pipeline:       $writePipeline,
                serviceRepo:    $this->serviceRepo,
                employeeRepo:   $this->employeeRepo,
                locationRepo:   $this->locationRepo,
                seRepo:         $this->seRepo,
                rateLimiter:    $plugin->rateLimiter(),
                ipResolver:     $plugin->clientIpResolver(),
                trustedProxies: $plugin->trustedProxies(),
                currency:       $currency,
                settings:       $this->settings,
                onBooked:       (new CustomerAccount\CustomerAccountCron($this->settings))->schedule(...),
            );
        });

        // Payments (minpin/v1/payments) — full CRUD with FSM enforcement
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Payments\PaymentsController {
            $plugin      = \MinPin\Plugin::instance();
            $paymentRepo = $plugin->paymentRepository();
            return new \MinPin\Modules\Appointment\Rest\Payments\PaymentsController(
                repo: $paymentRepo,
                serializer: new \MinPin\Modules\Appointment\Rest\Payments\PaymentsSerializer($plugin->gateways()),
                capChecker: $f->capChecker(),
                // Admin payment writes run in the request's single transaction owner.
                tx: $plugin->transactionRunner(),
                bookings: $this->onlinePayments()->bookings(),
                log: $this->activityLogger,
                list: new \MinPin\Modules\Appointment\Repositories\PaymentListQuery($this->dataStore),
                manual: $this->onlinePayments()->manual(),
                idempotency: $plugin->idempotencyStore(),
                held: $this->onlinePayments()->held(),
            );
        });

        // Payment intents (minpin/v1/payments/intent) — admin + HMAC-token flow
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Payments\PaymentIntentController {
            // Unscoped on purpose: public token (HMAC payment token, capability spec D12).
            $plugin          = \MinPin\Plugin::instance();
            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );
            return new \MinPin\Modules\Appointment\Rest\Payments\PaymentIntentController(
                bookingRepo:     $bookingRepo,
                paymentRepo:     $plugin->paymentRepository(),
                gatewayRegistry: $plugin->gateways(),
                hmacIssuer:      $plugin->hmacTokenIssuer(),
                capChecker:      $f->capChecker(),
                // Retry safety: replays the original intent instead of creating a second
                // one gateway-side (real money). Keyed on the HMAC payment token.
                idempotencyStore: $plugin->idempotencyStore(),
                tx:              $plugin->transactionRunner(),
                payability:      $this->onlinePayments()->payability(),
                rateLimiter:     $plugin->rateLimiter(),
                ipResolver:      $plugin->clientIpResolver(),
                trustedProxies:  $plugin->trustedProxies(),
                paymentService:  $plugin->payments(),
                log:             $this->activityLogger,
                events:          $this->eventDispatcher,
                items:           new \MinPin\Modules\Appointment\Payments\PaymentItems(fn (int $id): string => $this->findService($id)?->getTitle() ?: __('Service', 'minpin')),
            );
        });

        // Capture of a payment the customer approved (minpin/v1/payments/capture) — public
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Payments\PaymentCaptureController {
            $plugin = \MinPin\Plugin::instance();
            return new \MinPin\Modules\Appointment\Rest\Payments\PaymentCaptureController(
                bookings:       $this->onlinePayments()->bookings(),
                payments:       $plugin->paymentRepository(),
                gateways:       $plugin->gateways(),
                capture:        $this->onlinePayments()->capture(),
                rateLimiter:    $plugin->rateLimiter(),
                ipResolver:     $plugin->clientIpResolver(),
                trustedProxies: $plugin->trustedProxies(),
            );
        });

        // Webhooks (minpin/v1/webhooks/{gateway}) — public, signature-gated
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Payments\WebhookController {
            // Unscoped on purpose: anonymous, gateway-signature gated.
            $plugin = \MinPin\Plugin::instance();
            return new \MinPin\Modules\Appointment\Rest\Payments\WebhookController(
                gatewayRegistry: $plugin->gateways(),
                paymentService:  $plugin->payments(),
            );
        });

        // Settings (minpin/v1/settings)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Settings\SettingsController {
            $this->initRepositories();
            $store = new \MinPin\Modules\Appointment\Rest\Settings\WpOptionStore();
            // The preset repository is only queried when the "form" group is described.
            $env   = new \MinPin\Modules\Appointment\Rest\Settings\WpSettingsEnvironment($this->formPresetRepo);

            $registry = new \MinPin\Modules\Appointment\Rest\Settings\SettingsGroupRegistry();
            foreach ([
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\BookingSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\EmailsSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\FormSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\DeveloperSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\PaymentsSettingsHandler($store, $env),
                $this->googleCalendar->settings($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\TeamSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\AddonsSettingsHandler($store, $env),
                new \MinPin\Modules\Appointment\Rest\Settings\Handlers\SetupSettingsHandler($store, $env),
                ...($this->hasRecordsToImport() ? [new \MinPin\Modules\Appointment\Rest\Settings\Handlers\ImportSettingsHandler($store, $env)] : []),
            ] as $handler) {
                // groupId() returns literals; the environment is not touched here.
                $registry->register($handler);
            }

            // No (array) cast on the filter result: see SettingsGroupRegistry::registerExtensions().
            /**
             * Add-on settings groups for minpin/v1/settings.
             *
             * @param \MinPin\Modules\Appointment\Rest\Settings\GroupHandlerInterface[] $groups
             *        Return the array with your handlers added; core group ids cannot be replaced.
             */
            $registry->registerExtensions(apply_filters('minpin_settings_groups', []));

            return new \MinPin\Modules\Appointment\Rest\Settings\SettingsController(
                $registry, $f->capChecker(),
            );
        });

        // Email tools (minpin/v1/emails) — catalog, preview of unsaved settings, test email
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Emails\EmailToolsController {
            $store    = new \MinPin\Modules\Appointment\Rest\Settings\WpOptionStore();
            $env      = new \MinPin\Modules\Appointment\Rest\Settings\WpSettingsEnvironment();
            $settings = new \MinPin\Modules\Appointment\Rest\Settings\Handlers\EmailsSettingsHandler($store, $env);
            $preview  = new \MinPin\Modules\Appointment\Rest\Emails\EmailPreviewService(
                settings:     $settings,
                options:      $store,
                scope:        new DraftOptionsScope(),
                kit:          $this->emails,
                catalog:      new EmailCatalog(),
                sample:       $this->sampleBooking(),
                siteUrl:      static fn (): string => (string) home_url('/'),
            );

            return new \MinPin\Modules\Appointment\Rest\Emails\EmailToolsController(
                emails:      $preview,
                catalog:     new \MinPin\Modules\Appointment\Rest\Emails\EmailCatalogPresenter(
                    emails:         new EmailCatalog(),
                    settings:       $settings,
                    options:        $store,
                    env:            $env,
                    site:           new WpEmailRenderEnvironment($env),
                    booking:        $this->settings,
                    preview:        $preview,
                    // WPML or Polylang.
                    isMultilingual: static fn (): bool => defined('ICL_SITEPRESS_VERSION') || function_exists('pll_languages_list'),
                ),
                capChecker:  $f->capChecker(),
                rateLimiter: \MinPin\Plugin::instance()->rateLimiter(),
            );
        });

        // The owner's own notifications (minpin/v1/emails/custom)
        $factory->addBuilder(static fn (RestControllerFactory $f) => new \MinPin\Modules\Appointment\Rest\Emails\CustomNotificationsController(
            new \MinPin\WordPress\Emails\CustomNotifications(),
            $f->capChecker(),
        ));

        // Add-ons (minpin/v1/addons): what there is and what is switched on
        $factory->addBuilder(static fn (RestControllerFactory $f) => new \MinPin\Modules\Appointment\Rest\FormPage\FormPageController(
            $f->capChecker(),
        ));

        $factory->addBuilder(static fn (RestControllerFactory $f) => new \MinPin\Modules\Appointment\Rest\Addons\AddonsController(
            $f->capChecker(),
            new \MinPin\WordPress\Addons\AddonShop(),
        ));

        // Moving from another booking plugin (minpin/v1/import)
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Import\ImportController {
            $settings = new SettingsAdapter();
            $now      = new \DateTimeImmutable('now', new \DateTimeZone(wp_timezone_string()));

            return new \MinPin\Modules\Appointment\Rest\Import\ImportController(
                $f->capChecker(),
                $this->dataStore,
                new Import\ImportSources($this->dataStore, $now),
                fn (): Import\Importer => new Import\Importer(
                    $this->dataStore,
                    \MinPin\Plugin::instance()->transactionRunner(),
                    $now,
                    $settings->getCurrency(),
                    $settings->getCountry(),
                    wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
                ),
                $this->activityLogger,
                $settings->getCurrency(),
            );
        });

        // Setting the site up from one file (minpin/v1/setup)
        $factory->addBuilder(fn (RestControllerFactory $f) => new \MinPin\Modules\Appointment\Rest\Setup\SetupController(
            $f->capChecker(),
            $this->siteSetup(...),
        ));

        // Team and access (minpin/v1/team): MinPin roles of the site's users
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Team\TeamController {
            $this->initRepositories();
            $users  = new Team\SiteUsers();
            $rights = new Team\TeamRights($users);
            $audit  = new \MinPin\WordPress\Rest\AuditPipelineStage($this->activityLogger);
            $team   = new Team\TeamRoles(
                $users,
                new Team\BookingAccess(
                    $this->employeeRepo,
                    new \MinPin\Modules\Appointment\Repositories\ScheduleRepository($this->dataStore),
                    $this->locationRepo,
                    $users,
                ),
                $audit,
                $rights,
            );

            return new \MinPin\Modules\Appointment\Rest\Team\TeamController(
                $team,
                new Team\TeamAccounts(
                    $users,
                    new \MinPin\WordPress\Accounts\SiteAccounts(),
                    $rights,
                    $team,
                    new \MinPin\WordPress\Accounts\AccountLinks(),
                    new \MinPin\WordPress\Accounts\AccountMail(),
                    new Team\AccountLimits(\MinPin\Plugin::instance()->rateLimiter()),
                    $audit,
                ),
                $rights,
                $f->capChecker(),
            );
        });

        // The signed-in user's own account (minpin/v1/profile)
        $factory->addBuilder(fn (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Team\ProfileController => new \MinPin\Modules\Appointment\Rest\Team\ProfileController(
            new Team\OwnProfile(
                new Team\SiteUsers(),
                new \MinPin\WordPress\Accounts\SiteAccounts(),
                new \MinPin\WordPress\Accounts\AccountLinks(),
                new \MinPin\WordPress\Accounts\AccountMail(),
                new Team\AccountLimits(\MinPin\Plugin::instance()->rateLimiter()),
                new \MinPin\WordPress\Rest\AuditPipelineStage($this->activityLogger),
            ),
            $f->capChecker(),
        ));

        // Refunds (minpin/v1/refunds) — immutable WC-style child resource
        $factory->addBuilder(function (RestControllerFactory $f): \MinPin\Modules\Appointment\Rest\Refunds\RefundsController {
            $plugin      = \MinPin\Plugin::instance();
            $paymentRepo = $plugin->paymentRepository();

            $currency        = $this->settings->getCurrency();
            $reservationRepo = new \MinPin\Modules\Appointment\Repositories\ReservationRepository(
                $this->dataStore, $this->eventDispatcher, $currency,
            );
            $bookingRepo = new \MinPin\Modules\Appointment\Repositories\BookingRepository(
                $this->dataStore, $this->eventDispatcher, $reservationRepo, $currency,
            );

            $refundRepo   = new \MinPin\Core\Payments\RefundRepository($this->dataStore);
            $refundSource = new \MinPin\Core\Payments\RefundRepositoryRefundSource($refundRepo);
            $agg          = new \MinPin\Core\Payments\PaymentAggregationService(
                $paymentRepo, $refundSource, $bookingRepo,
            );

            $issuanceService = new \MinPin\Core\Payments\RefundIssuanceService(
                paymentRepository:  $paymentRepo,
                refundRepository:   $refundRepo,
                dataStore:          $this->dataStore,
                eventDispatcher:    $this->eventDispatcher,
                aggregationService: $agg,
                bookingRepository:  $bookingRepo,
                activityLogger:     $this->activityLogger,
            );

            return new \MinPin\Modules\Appointment\Rest\Refunds\RefundsController(
                refundRepo:      $refundRepo,
                paymentRepo:     $paymentRepo,
                serializer:      new \MinPin\Modules\Appointment\Rest\Refunds\RefundsSerializer(),
                issuanceService: $issuanceService,
                capChecker:      $f->capChecker(),
                // Staff reads only. The issuance service keeps the unscoped $bookingRepo:
                // writes need minpin_manage_payments, which no scoped role holds.
                bookings:        $bookingRepo->withScope($f->bookingScope()),
                scope:           $f->bookingScope(),
                gateways:        $plugin->gateways(),
                idempotency:     $plugin->idempotencyStore(),
            );
        });
    }
}
