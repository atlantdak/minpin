<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our own tables, or the database server itself: WordPress has no functions for them.

namespace MinPin;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Capabilities\CapabilitiesManager;
use MinPin\Core\Contracts\AdminContributorInterface;
use MinPin\Core\Contracts\AdminContext;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Customers\DeletedAccountUnlinker;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Module\ModuleRegistry;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\PaymentService;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Core\Payments\RefundRepositoryRefundSource;
use MinPin\Modules\Appointment\BookingService\BookingFsmValidator;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Core\Schema\SchemaManager;
use MinPin\Core\Schema\Tables\ActivityLogTableSchema;
use MinPin\Core\Schema\Tables\CustomersTableSchema;
use MinPin\Core\Schema\Tables\EmployeeGatewayAccountsTableSchema;
use MinPin\Core\Schema\Tables\PaymentEventsTableSchema;
use MinPin\Core\Schema\Tables\PaymentsTableSchema;
use MinPin\Core\Schema\Tables\RateLimitsTableSchema;
use MinPin\Core\Schema\Tables\RefundsTableSchema;
use MinPin\Core\Schema\Tables\IdempotencyKeysTableSchema;
use MinPin\Core\Schema\Tables\UsedTokensTableSchema;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\FieldGateFilter;
use MinPin\Core\Security\HmacTokenIssuer;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\AppointmentModule;
use MinPin\WordPress\Admin\AdminPageController;
use MinPin\WordPress\Admin\AssetEnqueuer;
use MinPin\WordPress\Admin\BootPayloadBuilder;
use MinPin\WordPress\Admin\CapabilityProvider;
use MinPin\WordPress\Admin\BrandContributor;
use MinPin\WordPress\Admin\CoreShellContributor;
use MinPin\WordPress\Admin\EmbeddedWpAdminHost;
use MinPin\WordPress\Admin\EnvContributor;
use MinPin\WordPress\Admin\FeatureFlagProvider;
use MinPin\WordPress\Admin\FlagsContributor;
use MinPin\WordPress\Admin\MenuRegistrar;
use MinPin\WordPress\Admin\PreferencesContributor;
use MinPin\WordPress\Admin\RouteRegistry;
use MinPin\WordPress\Admin\RouteResolver;
use MinPin\WordPress\Admin\SettingsContributor;
use MinPin\WordPress\Admin\Standalone\AccountScreens;
use MinPin\WordPress\Admin\Standalone\AppAddress;
use MinPin\WordPress\Admin\Standalone\StandaloneHost;
use MinPin\WordPress\Admin\Standalone\WordPressAccess;
use MinPin\WordPress\Admin\Standalone\WpAdminGate;
use MinPin\WordPress\Admin\ViewerContributor;
use MinPin\WordPress\Capabilities\AppointmentCapabilitiesProvider;
use MinPin\WordPress\Capabilities\CoreCapabilitiesProvider;
use MinPin\WordPress\Capabilities\CustomerAdminBar;
use MinPin\WordPress\DataStore\WpDataStore;
use MinPin\WordPress\Event\WpEventDispatcher;
use MinPin\WordPress\Preferences\UserPreferencesRepository;
use MinPin\WordPress\Rest\EmbedResolver;
use MinPin\WordPress\Rest\FieldsTrimmer;
use MinPin\WordPress\Rest\ResponsePipeline;

class Plugin
{
    private static ?self $instance = null;

    private TransactionRunner $transactionRunner;
    private WpDataStore $dataStore;
    private WpEventDispatcher $eventDispatcher;
    private SchemaManager $schemaManager;
    private ModuleRegistry $moduleRegistry;
    private GatewayRegistry $gatewayRegistry;
    private PaymentRepository $paymentRepository;
    private PaymentService $paymentService;
    private CustomerRepository $customerRepository;
    private ActivityLogger $activityLogger;
    private CapabilitiesManager $capabilitiesManager;

    private ClientIpResolver $clientIpResolver;
    private TrustedProxies $trustedProxies;
    private RateLimiter $rateLimiter;
    private IdempotencyStore $idempotencyStore;
    private HmacTokenIssuer $hmacTokenIssuer;
    private FieldGateFilter $fieldGateFilter;
    private ResponsePipeline $responsePipeline;

    private bool $booted = false;
    private bool $adminBooted = false;

    private function __construct()
    {
        // Core infrastructure
        // One transaction owner per request: WpDataStore::transaction() and every
        // write path that needs a transaction receive this runner instead of opening their own.
        $wpdb = $GLOBALS['wpdb'];
        $this->transactionRunner = new TransactionRunner($wpdb);
        $this->dataStore = new WpDataStore($wpdb, $this->transactionRunner);
        $this->eventDispatcher = new WpEventDispatcher();
        $this->schemaManager = new SchemaManager();
        $this->moduleRegistry = new ModuleRegistry($this->schemaManager);
        $this->gatewayRegistry = new GatewayRegistry();
        $this->capabilitiesManager = new CapabilitiesManager();

        // Register core table schemas
        $this->schemaManager->registerSchemas([
            new CustomersTableSchema(),
            new PaymentsTableSchema(),
            new PaymentEventsTableSchema(),
            new RefundsTableSchema(),
            new EmployeeGatewayAccountsTableSchema(),
            new ActivityLogTableSchema(),
            new RateLimitsTableSchema(),
            new IdempotencyKeysTableSchema(),
            new UsedTokensTableSchema(),
        ]);

        // Repositories
        $this->customerRepository = new CustomerRepository($this->dataStore, $this->eventDispatcher);
        $this->paymentRepository = new PaymentRepository($this->dataStore, $this->eventDispatcher);

        // Services
        $this->activityLogger = new ActivityLogger(
            $this->dataStore,
            fn (): string => $this->clientIpResolver->resolve($_SERVER, $this->trustedProxies->cidrs()),
        );

        // Build PaymentService with ALL required dependencies (B5).
        // BookingRepository / ReservationRepository are instantiated here so that
        // PaymentService::recordEvent() can auto-transition bookings on refund_completed.
        // These instances are separate from the ones in AppointmentModule (which are created
        // later during module boot) — that is intentional: each has its own identity map
        // (no cross-contamination risk since they operate on different request paths).
        $reservationRepo    = new ReservationRepository($this->dataStore, $this->eventDispatcher);
        $bookingRepoForPayments = new BookingRepository($this->dataStore, $this->eventDispatcher, $reservationRepo);
        $refundRepo         = new RefundRepository($this->dataStore);
        $refundSource       = new RefundRepositoryRefundSource($refundRepo);
        $aggregationService = new PaymentAggregationService(
            $this->paymentRepository,
            $refundSource,
            $bookingRepoForPayments,
        );

        $this->paymentService = new PaymentService(
            paymentRepository:  $this->paymentRepository,
            gatewayRegistry:    $this->gatewayRegistry,
            moduleRegistry:     $this->moduleRegistry,
            dataStore:          $this->dataStore,
            eventDispatcher:    $this->eventDispatcher,
            aggregationService: $aggregationService,
            bookingRepository:  $bookingRepoForPayments,
            bookingFsmValidator: new BookingFsmValidator(),
            refundRepository:   $refundRepo,
            activityLogger:     $this->activityLogger,
        );

        // Phase 5b-3a infrastructure
        $this->clientIpResolver = new ClientIpResolver();
        $this->trustedProxies = new TrustedProxies();
        $this->rateLimiter = new RateLimiter();
        $this->idempotencyStore = new IdempotencyStore();
        $this->fieldGateFilter = new FieldGateFilter();
        $this->hmacTokenIssuer = new HmacTokenIssuer(
            secret: $this->resolveHmacSecret(),
        );
        $this->responsePipeline = new ResponsePipeline(
            $this->fieldGateFilter,
            new EmbedResolver(),
            new FieldsTrimmer(),
        );

        // Register core capabilities
        CoreCapabilitiesProvider::register($this->capabilitiesManager);

        // Register modules
        $capChecker = new \MinPin\WordPress\Rest\CapChecker();
        $appointmentModule = new AppointmentModule(
            $this->dataStore,
            $this->eventDispatcher,
            $this->customerRepository,
            $this->activityLogger,
            new \MinPin\Modules\Appointment\SettingsAdapter(),
            $this->responsePipeline,
            $capChecker,
        );
        $this->moduleRegistry->register($appointmentModule);

        // Register appointment capabilities
        AppointmentCapabilitiesProvider::register($this->capabilitiesManager);
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Boot the plugin: register hooks and routes.
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        add_action('deleted_user', (new DeletedAccountUnlinker($this->dataStore))->unlink(...));

        // Lazy schema upgrade on plugins_loaded (supports Multisite per-site upgrades)
        add_action('plugins_loaded', [$this, 'maybeUpgradeSchema'], 20);

        // Create the roles of a new site and keep every role holding what CapabilityRegistry
        // grants it. Roles and translations (role names) are loaded by then.
        add_action('init', [$this, 'ensureRoleCapabilities'], 20);
        CustomerAdminBar::register();

        // Multisite: create tables for new sites
        add_action('wp_initialize_site', [$this, 'onNewSite'], 99);

        // Multisite: add plugin tables to drop list when site is deleted
        add_filter('wpmu_drop_tables', [$this, 'onDropTables']);

        // Boot registered modules (calls module->register(), wires REST routes)
        $this->moduleRegistry->boot();

        // Payment gateways register themselves here, those of other plugins too: docs/addons/payment-gateways.md.
        add_action('init', function (): void {
            if (function_exists('do_action')) {
                do_action('minpin_register_gateways', $this->gatewayRegistry);
            }
        }, 15);

        // Boot the admin SPA host — deferred to init so $wp_rewrite is available for rest_url()
        // and after ensureRoleCapabilities(): it reads the rights of the viewer.
        add_action('init', [$this, 'bootAdmin'], 21);

        // For a screen that has been open for longer than its nonce lives (core/api/session.ts).
        add_action('wp_ajax_minpin_session', static function (): void {
            wp_send_json(['user' => get_current_user_id(), 'nonce' => wp_create_nonce('wp_rest')]);
        });

        if (AppAddress::isEnabled()) {
            AppAddress::register();
            (new WpAdminGate())->register();
            (new StandaloneHost(
                app: fn (): AdminPageController => $this->buildAdminPage($this->standaloneEnv())[2],
                screens: new AccountScreens(
                    $this->rateLimiter,
                    fn (): string => $this->clientIpResolver->resolve($_SERVER, $this->trustedProxies->cidrs()),
                ),
                preferences: new UserPreferencesRepository(),
            ))->register();
        }
    }

    /**
     * Run on plugin activation.
     */
    public function activate(bool $networkWide = false): void
    {
        if ($networkWide && is_multisite()) {
            $siteIds = get_sites(['fields' => 'ids', 'number' => 0]);
            foreach ($siteIds as $siteId) {
                switch_to_blog($siteId);
                $this->activateSite();
                restore_current_blog();
            }
        } else {
            $this->activateSite();
        }
    }

    /**
     * Activate for a single site.
     */
    private function activateSite(): void
    {
        $isNew = get_option('minpin_table_version_minpin_bookings', '') === '';
        $this->schemaManager->applyAll();
        $this->capabilitiesManager->apply();
        if ($isNew) {
            // A site that already takes bookings keeps the phone optional until its owner decides.
            add_option('minpin_phone_required', '1');
        }

        foreach ($this->moduleRegistry->getAll() as $module) {
            $module->activate();
        }
    }

    /**
     * Run on plugin deactivation. Tables are preserved; modules take their cron jobs back.
     */
    public function deactivate(bool $networkWide = false): void
    {
        foreach ($networkWide && is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [0] as $siteId) {
            if ($siteId !== 0) {
                switch_to_blog($siteId);
            }
            foreach ($this->moduleRegistry->getAll() as $module) {
                $module->deactivate();
            }
            if ($siteId !== 0) {
                restore_current_blog();
            }
        }
    }

    /**
     * Check and apply schema upgrades on plugins_loaded. One request does it, on a large site for many
     * seconds; the others wait, because this code cannot work with the old tables.
     */
    public function maybeUpgradeSchema(): void
    {
        $outdated = array_filter(
            $this->schemaManager->getSchemas(),
            static fn ($schema): bool => get_option('minpin_table_version_' . $schema->getTableName(), '') !== $schema->getVersion(),
        );
        if ($outdated === []) {
            return;
        }

        global $wpdb;
        $lock = 'minpin_schema_' . md5((defined('DB_NAME') ? (string) DB_NAME : '') . '|' . $wpdb->prefix);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 20)', $lock)) === '0') {
            return; // still going on
        }
        try {
            wp_cache_delete('alloptions', 'options'); // it may have just finished
            foreach ($outdated as $schema) {
                $this->schemaManager->apply($schema);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * Capabilities are granted on activation. Installs that upgraded without reactivation
     * get the missing ones here — CapabilitiesManager::ensureApplied() writes only when a role lacks
     * a capability the registry grants it.
     */
    public function ensureRoleCapabilities(): void
    {
        $this->capabilitiesManager->ensureApplied();
    }

    /**
     * Multisite: create tables when a new site is initialized.
     */
    public function onNewSite(\WP_Site $site): void
    {
        // Active only on some sites of the network: the new one gets its tables when it is switched on there.
        if (!isset(((array) get_site_option('active_sitewide_plugins', []))[plugin_basename(PLUGIN_FILE)])) {
            return;
        }
        switch_to_blog((int) $site->blog_id);
        $this->activateSite();
        restore_current_blog();
    }

    /**
     * Multisite: add plugin tables to the list of tables to drop.
     *
     * @param string[] $tables
     * @return string[]
     */
    public function onDropTables(array $tables): array
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $pluginTables = $this->schemaManager->getAllTableNames($wpdb->prefix);

        return array_merge($tables, $pluginTables);
    }

    public function buildAdminHost(): EmbeddedWpAdminHost
    {
        [$registry, $contributors, $controller] = $this->buildAdminPage($this->embeddedEnv());

        return new EmbeddedWpAdminHost(
            registry: $registry,
            contributors: $contributors,
            menuRegistrar: new MenuRegistrar(\MinPin\WordPress\Admin\BrandIcons::menuIcon(\MinPin\PLUGIN_FILE)),
            controller: $controller,
            themeAttribute: new \MinPin\WordPress\Admin\ThemeAttribute(new UserPreferencesRepository()),
            embeddedScreen: new \MinPin\WordPress\Admin\EmbeddedScreen(),
            brandIcons: new \MinPin\WordPress\Admin\BrandIcons(\MinPin\PLUGIN_FILE),
        );
    }

    private function embeddedEnv(): EnvContributor
    {
        return new EnvContributor(
            pluginVersion: defined('\MinPin\VERSION') ? \MinPin\VERSION : '0.0.0',
            layoutMode: 'embedded-wp-admin',
            restRoot: function_exists('rest_url') ? rest_url() : '/wp-json/',
            nonce: function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
            assetsUrl: function_exists('plugins_url') ? plugins_url('assets/', \MinPin\PLUGIN_FILE) : '/assets/',
            adminUrl: function_exists('admin_url') ? admin_url('admin.php') : '/wp-admin/admin.php',
            appBaseUrl: function_exists('admin_url') ? admin_url('admin.php?page=minpin') : '/wp-admin/admin.php?page=minpin',
            dashboardUrl: function_exists('admin_url') ? admin_url() : '/wp-admin/',
            profileUrl: function_exists('admin_url') ? admin_url('admin.php?page=minpin&module=profile') : '/wp-admin/admin.php?page=minpin&module=profile',
            // wp_logout_url() is escaped for HTML; the app needs the address itself.
            logoutUrl: function_exists('wp_logout_url')
                ? str_replace('&amp;', '&', wp_logout_url(function_exists('admin_url') ? admin_url() : '/wp-admin/'))
                : '/wp-login.php?action=logout',
            nonceUrl: function_exists('admin_url') ? admin_url('admin-ajax.php?action=minpin_session') : '',
            standaloneUrl: AppAddress::isEnabled() && function_exists('get_option') ? AppAddress::url() : '',
        );
    }

    /** Without links into wp-admin for those who are kept out of it. */
    private function standaloneEnv(): EnvContributor
    {
        $keptOut = WordPressAccess::isKeptOut(wp_get_current_user());

        return new EnvContributor(
            pluginVersion: \MinPin\VERSION,
            layoutMode: StandaloneHost::MODE,
            restRoot: rest_url(),
            nonce: wp_create_nonce('wp_rest'),
            assetsUrl: plugins_url('assets/', \MinPin\PLUGIN_FILE),
            adminUrl: $keptOut ? '' : admin_url('admin.php'),
            appBaseUrl: AppAddress::url(),
            dashboardUrl: $keptOut ? '' : admin_url(),
            profileUrl: AppAddress::url(['module' => 'profile']),
            logoutUrl: AccountScreens::logoutUrl(),
            nonceUrl: admin_url('admin-ajax.php?action=minpin_session'),
        );
    }

    /** @return array{RouteRegistry, list<AdminContributorInterface>, AdminPageController} */
    private function buildAdminPage(EnvContributor $env): array
    {
        $prefsRepo = new UserPreferencesRepository();

        $coreContributors = [
            new CoreShellContributor(),
            $env,
            new ViewerContributor(
                capProvider: new CapabilityProvider(),
                knownCaps: $this->collectKnownCapabilities(),
            ),
            new BrandContributor(),
            new PreferencesContributor($prefsRepo),
            new FlagsContributor(new FeatureFlagProvider([
                'dashboard_drag_drop' => false,
            ])),
            new SettingsContributor(function () {
                /** @var AppointmentModule|null $mod */
                $mod = $this->moduleRegistry->get('appointments');
                return $mod !== null ? $mod->getAdminSettingsSummary() : [];
            }),
        ];

        // Discover module contributors
        $moduleContributors = [];
        foreach ($this->moduleRegistry->getModules() as $module) {
            if ($module instanceof AdminContributorInterface) {
                $moduleContributors[] = $module;
            }
        }

        $allContributors = array_merge($coreContributors, $moduleContributors);
        $registry = RouteRegistry::fromContributors($allContributors);

        $capabilities = (new CapabilityProvider())->buildMap($this->collectKnownCapabilities());

        $ctx = new AdminContext(
            userId: function_exists('get_current_user_id') ? get_current_user_id() : 0,
            locale: function_exists('get_user_locale') ? get_user_locale() : 'en_US',
            timezone: \MinPin\WordPress\Admin\SiteTimezone::name(),
        );

        $controller = new AdminPageController(
            resolver: new RouteResolver($registry, $capabilities),
            builder: new BootPayloadBuilder(),
            enqueuer: new AssetEnqueuer(),
            contributors: $allContributors,
            registry: $registry,
            ctx: $ctx,
        );

        return [$registry, $allContributors, $controller];
    }

    /** @return list<string> */
    private function collectKnownCapabilities(): array
    {
        $caps = [];
        foreach ($this->moduleRegistry->getModules() as $module) {
            if ($module instanceof AdminContributorInterface) {
                $caps = array_merge($caps, $module->contributeCapabilities());
            }
        }
        $caps = array_merge($caps, (new CoreShellContributor())->contributeCapabilities());
        return array_values(array_unique($caps));
    }

    /**
     * Wire the admin host into WordPress. Called from boot().
     */
    public function bootAdmin(): void
    {
        if ($this->adminBooted) {
            return;
        }
        $this->adminBooted = true;

        if (!function_exists('is_admin') || !is_admin()) {
            return;
        }
        $this->buildAdminHost()->register();
    }

    // -- Public API accessors --

    public function transactionRunner(): TransactionRunner
    {
        return $this->transactionRunner;
    }

    public function dataStore(): WpDataStore
    {
        return $this->dataStore;
    }

    public function eventDispatcher(): WpEventDispatcher
    {
        return $this->eventDispatcher;
    }

    public function schemaManager(): SchemaManager
    {
        return $this->schemaManager;
    }

    public function modules(): ModuleRegistry
    {
        return $this->moduleRegistry;
    }

    public function gateways(): GatewayRegistry
    {
        return $this->gatewayRegistry;
    }

    public function payments(): PaymentService
    {
        return $this->paymentService;
    }

    public function paymentRepository(): PaymentRepository
    {
        return $this->paymentRepository;
    }

    public function customers(): CustomerRepository
    {
        return $this->customerRepository;
    }

    public function activityLogger(): ActivityLogger
    {
        return $this->activityLogger;
    }

    public function capabilities(): CapabilitiesManager
    {
        return $this->capabilitiesManager;
    }

    public function clientIpResolver(): ClientIpResolver { return $this->clientIpResolver; }
    public function trustedProxies(): TrustedProxies { return $this->trustedProxies; }
    public function rateLimiter(): RateLimiter { return $this->rateLimiter; }
    public function idempotencyStore(): IdempotencyStore { return $this->idempotencyStore; }
    public function hmacTokenIssuer(): HmacTokenIssuer { return $this->hmacTokenIssuer; }
    public function fieldGateFilter(): FieldGateFilter { return $this->fieldGateFilter; }
    public function responsePipeline(): ResponsePipeline { return $this->responsePipeline; }

    private function resolveHmacSecret(): string
    {
        $stored = function_exists('get_option') ? (string) get_option('minpin_hmac_secret', '') : '';
        if ($stored === '') {
            $stored = bin2hex(random_bytes(32));
            if (function_exists('update_option')) {
                update_option('minpin_hmac_secret', $stored, false);
            }
        }
        $salt = defined('SECURE_AUTH_SALT') ? SECURE_AUTH_SALT : '';
        return hash('sha256', $salt . '|' . $stored);
    }
}
