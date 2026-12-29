<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Addons;

use MinPin\Core\Addons\AddonRegistry;
use MinPin\WordPress\Addons\AddonLicenses;
use MinPin\WordPress\Addons\AddonList;
use MinPin\WordPress\Addons\AddonShop;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET  /minpin/v1/addons — the add-ons and the state of each. For those who manage plugins. With ?ask_shop=1
 *      an administrator lets the site ask the website of the product for prices and new versions.
 * POST /minpin/v1/addons/license {key} — a license key. For administrators of the site; nobody else sees licenses.
 *
 * POST /minpin/v1/addons/{id} {active} — switches an installed add-on on or off, like the Plugins screen of WordPress.
 */
final class AddonsController extends WP_REST_Controller
{
    public const CAP         = 'activate_plugins';
    public const LICENSE_CAP = 'manage_options';

    public function __construct(private readonly CapChecker $capChecker, private readonly AddonShop $shop)
    {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'addons';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_list'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['ask_shop' => ['type' => 'boolean', 'default' => false]],
            ],
        ]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/license', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'activate_license'],
                'permission_callback' => [$this, 'license_permission_callback'],
                'args'                => ['key' => ['type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => 256]],
            ],
        ]);
        // After /license, which it would take for an add-on.
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[a-z][a-z0-9_]*)', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'switch_addon'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['active' => ['type' => 'boolean', 'required' => true]],
            ],
        ]);
    }

    public function switch_addon(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $this->loadPluginFunctions();
        $file = AddonList::plugin((string) $request->get_param('id'), AddonRegistry::all(), get_plugins());
        if ($file === null) {
            return new WP_Error('minpin_addon_not_installed', __('This add-on is not installed.', 'minpin'), ['status' => 404]);
        }
        $isOn = (bool) $request->get_param('active');
        if (is_multisite() && is_plugin_active_for_network($file)) {
            return new WP_Error('minpin_addon_of_network', __('This add-on is switched on for the whole network. Only its administrator can change that.', 'minpin'), ['status' => 409]);
        }
        if (!current_user_can($isOn ? 'activate_plugin' : 'deactivate_plugin', $file)) {
            return ErrorFactory::insufficientCapability(self::CAP);
        }
        if (!$isOn) {
            deactivate_plugins($file);
        } elseif (($result = activate_plugin($file)) instanceof WP_Error) {
            // WordPress ends the reason with a link to its own screen.
            $reason = (string) preg_replace('#<a\b.*?</a>\.?#is', '', $result->get_error_message());

            return new WP_Error('minpin_addon_not_switched', trim(wp_strip_all_tags($reason)), ['status' => 409]);
        }

        return new WP_REST_Response(['active' => is_plugin_active($file)], 200);
    }

    private function loadPluginFunctions(): void
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
    }

    public function permission_callback(): bool|WP_Error
    {
        return $this->capChecker->can(self::CAP) ? true : ErrorFactory::insufficientCapability(self::CAP);
    }

    public function license_permission_callback(): bool|WP_Error
    {
        $isAllowed = $this->permission_callback();

        return $isAllowed === true && !$this->capChecker->can(self::LICENSE_CAP)
            ? ErrorFactory::insufficientCapability(self::LICENSE_CAP)
            : $isAllowed;
    }

    public function get_list(WP_REST_Request $request): WP_REST_Response
    {
        $this->loadPluginFunctions();
        $shop     = $this->capChecker->can(self::LICENSE_CAP) ? $this->shop : null;
        $isSilent = $shop !== null && (bool) $request->get_param('ask_shop') && !$shop->refresh();

        return new WP_REST_Response([
            'items'        => AddonList::build(AddonRegistry::all(), get_plugins(), is_plugin_active(...), $shop),
            'bundle_url'   => $shop?->link('bundle'),
            'bundle_price' => $shop?->price('bundle'),
            'account_url'  => $shop?->link('account'),
            'currency'     => $shop?->currency() ?? 'USD',
            'shop'         => match (true) {
                $shop === null    => null,
                $isSilent         => 'silent',
                $shop->isKnown()  => 'answered',
                default           => 'not_asked',
            },
        ], 200);
    }

    public function activate_license(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $result = (new AddonLicenses(AddonRegistry::all()))->activate(trim((string) $request->get_param('key')));
        if ($result['activated'] !== []) {
            return new WP_REST_Response(['activated' => $result['activated']], 200);
        }
        if (!$result['answered']) {
            return new WP_Error('minpin_license_no_answer', __('The license server did not answer. Try again later.', 'minpin'), ['status' => 502]);
        }

        return new WP_Error(
            'minpin_license_refused',
            implode(' ', [
                __('This key does not suit any add-on that waits for a license. Check the key, and that the add-on you bought is switched on.', 'minpin'),
                ...$result['reasons'],
            ]),
            ['status' => 422],
        );
    }
}
