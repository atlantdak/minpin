<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Shortcode;

use MinPin\Core\Identity\CallingCode;
use MinPin\Core\Payments\PublicGatewayPolicy;
use MinPin\Modules\Appointment\BookingTerms;
use MinPin\Modules\Appointment\FormFields\ContactFields;
use MinPin\Modules\Appointment\FormFields\FormFields;
use MinPin\Modules\Appointment\FormLayout\FormDesign;
use MinPin\Modules\Appointment\FormLayout\FormLayoutConfig;
use MinPin\Modules\Appointment\FormLayout\FormLayoutDefaults;
use MinPin\Modules\Appointment\FormLayout\FormLooks;
use MinPin\Modules\Appointment\FormLayout\PrefillReconciler;
use MinPin\Modules\Appointment\Repositories\FormPresetRepository;
use MinPin\Modules\Appointment\Repositories\ServiceCategoryRepository;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\BotCheck\BotChecks;
use MinPin\WordPress\I18n\TextDomain;

class AppointmentFormShortcode
{
    private static bool $sharedConfigRendered = false;

    private const PREFILL_KEYS = ['service_id', 'employee_id', 'location_id', 'category_id'];

    public function __construct(
        private readonly FormPresetRepository $presetRepo,
        private readonly PrefillReconciler $prefillReconciler,
        private readonly SettingsAdapter $settings,
        private readonly ?PublicGatewayPolicy $gateways = null,
        private readonly ?ServiceCategoryRepository $categories = null,
    ) {
    }

    /**
     * @param array<string, mixed> $atts
     */
    public function render(array $atts): string
    {
        $atts = $atts ?: [];

        // 1. Resolve preset
        $presetSlug = $atts['preset'] ?? null;
        $preset = $presetSlug
            ? $this->presetRepo->findBySlug($presetSlug)
            : $this->presetRepo->findDefault();

        $configArray = $preset !== null
            ? $preset->getConfig()
            : FormLayoutDefaults::fourStep();

        $config = FormLayoutConfig::fromArray($configArray);

        // 2. Extract and reconcile prefills
        $prefills = $this->extractPrefills($atts);
        $prefills = $this->prefillReconciler->reconcile($prefills);

        // 3. The design: a block keeps its own as one object, a shortcode as attributes.
        $own    = is_array($atts['design'] ?? null) ? $atts['design'] : $atts;
        $design = FormDesign::from($own)->over($config->getDesign());

        // Without a service chosen for them customers must see the list.
        $hidden = $design->hidden();
        if (!isset($prefills['service_id'])) {
            $hidden = array_values(array_diff($hidden, ['service']));
        }
        $view   = $design->view();
        $layout = $this->prefillReconciler->resolveLayout($config, $this->settings, $hidden);

        // 4. Per-instance config
        $instanceConfig = [
            'layout' => FormLayoutDefaults::translateTitles($layout->toArray()),
            'prefills' => $prefills,
            'labels' => (object) $design->labels(),
            'hide_category' => in_array('category', $hidden, true),
            'view' => (object) $view,
        ];

        // 5. Enqueue assets
        wp_enqueue_script_module('minpin-appointment-form');
        wp_enqueue_style('minpin-appointment-form');
        if ((FormLooks::find($view['look'] ?? '')['style'] ?? '') !== '') {
            wp_enqueue_style(FormLooks::handle($view['look']));
        }

        // 6. Render
        $output = $this->maybeRenderSharedConfig();

        $id    = self::htmlId($atts) ?: 'minpin-af-' . wp_unique_id();
        $style = $design->style();
        $output .= sprintf(
            '<div id="%s" class="%s"%s%s data-config="%s"></div>',
            esc_attr($id),
            esc_attr(trim('minpin-appointment-form ' . self::htmlClasses($atts))),
            self::viewAttributes($view),
            $style !== '' ? sprintf(' style="%s"', esc_attr($style)) : '',
            esc_attr(wp_json_encode($instanceConfig, JSON_HEX_TAG | JSON_HEX_AMP))
        );

        return $output;
    }

    /**
     * @param array<string, mixed> $atts
     * @return array<string, int>
     */
    private function extractPrefills(array $atts): array
    {
        $prefills = [];
        foreach (self::PREFILL_KEYS as $key) {
            if (isset($atts[$key]) && is_numeric($atts[$key])) {
                $prefills[$key] = (int) $atts[$key];
            }
        }
        return $prefills;
    }

    /**
     * The styles start from these, before the script runs.
     *
     * @param array<string, string> $view
     */
    private static function viewAttributes(array $view): string
    {
        $html = '';
        foreach (array_intersect_key($view, ['look' => 1, 'layout' => 1, 'density' => 1, 'width' => 1]) as $name => $value) {
            $html .= sprintf(' data-%s="%s"', $name, esc_attr($value));
        }

        return $html;
    }

    /** @param array<string, mixed> $atts */
    private static function htmlId(array $atts): string
    {
        $id = is_string($atts['html_id'] ?? null) ? trim($atts['html_id']) : '';

        return preg_match('/^[A-Za-z][\w-]*$/D', $id) === 1 ? $id : '';
    }

    /**
     * Classes the owner gave: html_class of a shortcode, "Additional CSS class(es)" of a block.
     *
     * @param array<string, mixed> $atts
     */
    private static function htmlClasses(array $atts): string
    {
        $given = array_filter([$atts['html_class'] ?? '', $atts['className'] ?? ''], 'is_string');

        return implode(' ', array_filter(array_map(
            static fn (string $class): string => (string) preg_replace('/[^\w-]/', '', $class),
            preg_split('/\s+/', implode(' ', $given)) ?: [],
        )));
    }

    private function maybeRenderSharedConfig(): string
    {
        if (self::$sharedConfigRendered) {
            return '';
        }
        self::$sharedConfigRendered = true;

        $shared = [
            'restBase' => rest_url('minpin/v1'),
            'settings' => $this->getPublicSettings(),
            'locale' => str_replace('_', '-', determine_locale()),
            'i18n' => (object) TextDomain::forModule('minpin-appointment-form'),
        ];

        return sprintf(
            '<script type="application/json" id="minpin-appointment-form-shared">%s</script>',
            wp_json_encode($shared, JSON_HEX_TAG | JSON_HEX_AMP)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getPublicSettings(): array
    {
        return [
            'currency' => $this->settings->getCurrency(),
            'currency_symbol' => $this->settings->getCurrencySymbol(),
            'currency_position' => $this->settings->getCurrencyPosition(),
            'decimal_separator' => $this->settings->getDecimalSeparator(),
            'thousand_separator' => $this->settings->getThousandSeparator(),
            'number_of_decimals' => $this->settings->getDecimalsCount(),
            'timezone' => wp_timezone_string(),
            'time_step' => $this->settings->getTimeStep(),
            'confirmation_mode' => $this->settings->getConfirmationMode()->value,
            'multibooking_enabled' => $this->settings->isMultibookingEnabled(),
            'coupons_enabled' => $this->settings->isCouponsEnabled(),
            'account_opt_in' => $this->settings->getCustomerAccountCreationMode() === 'create_by_customer_request',
            'phone_required' => $this->settings->isPhoneRequired(),
            'phone_country' => $this->settings->getCountry(),
            'phone_codes' => CallingCode::all(),
            'time_format' => (string) get_option('time_format', 'g:i a'),
            'meridiem' => $this->meridiem(),
            'week_start' => (int) get_option('start_of_week', 1),
            'show_end_time' => $this->settings->showsEndTime(),
            'categories' => $this->categories?->namesInUse() ?? [],
            'terms' => (new BookingTerms($this->settings))->page(),
            'contact_fields' => ContactFields::toArray(),
            'form_fields' => (new FormFields())->toArray(),
            'bot_check' => (new BotChecks())->forForm(),
            'public_gateways' => $this->gateways?->listForForm($this->settings->getDefaultPaymentMethod()) ?? [],
        ];
    }

    /** @return array<string, string> am, pm, AM and PM in the language of the page */
    private function meridiem(): array
    {
        global $wp_locale;
        $words = ['am', 'pm', 'AM', 'PM'];

        return array_combine($words, array_map(
            static fn (string $word): string => $wp_locale instanceof \WP_Locale ? $wp_locale->get_meridiem($word) : $word,
            $words,
        ));
    }

    /**
     * Reset the static flag (for testing only).
     */
    public static function resetSharedConfigFlag(): void
    {
        self::$sharedConfigRendered = false;
    }
}
