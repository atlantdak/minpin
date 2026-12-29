<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\FormLayout;

/**
 * How a booking form looks and what it asks: the one list of settings behind the "design" part of a
 * form preset, the "design" attribute of the block and the attributes of the shortcode. A place adds
 * its own values over those of the preset. Order and steps are in the preset itself.
 *
 * Settings are only added here; a change of meaning needs a new FormLayoutConfig::VERSION.
 */
final class FormDesign
{
    private const HIDEABLE = ['category', 'service', 'employee', 'location'];

    private const TEXTS = ['title', 'label_service', 'label_category', 'label_employee', 'label_location', 'label_date', 'button_text'];

    private const COLORS = ['color', 'text_color', 'background_color'];

    private const CHOICES = [
        'layout'       => ['steps', 'summary', 'accordion'],
        'density'      => ['compact', 'regular', 'spacious'],
        'width'        => ['narrow', 'regular', 'wide', 'full'],
        'service_view' => ['list', 'tiles'],
        'choices'      => ['cards', 'dropdown'],
        'calendar'     => ['month', 'week'],
        'open'         => ['page', 'popup'],
        'font'         => ['system', 'site', 'serif'],
        'corners'      => ['square', 'rounded', 'round'],
        'button_style' => ['filled', 'outline'],
        'button_shape' => ['square', 'rounded', 'pill'],
        'button_width' => ['auto', 'full'],
    ];

    /** The part of the choices that the form itself reads, not only its styles. */
    private const VIEW = ['look', 'layout', 'density', 'width', 'service_view', 'choices', 'calendar', 'open'];

    /** Names of fonts as CSS takes them, and nothing that could end the declaration. */
    private const FONT_NAMES = '/^[\p{L}\d ,_-]{1,200}$/uD';

    private const RADII = ['square' => ['0', '0'], 'rounded' => ['6px', '8px'], 'round' => ['14px', '20px']];

    /** @param array<string, string|list<string>> $values */
    private function __construct(private readonly array $values)
    {
    }

    /**
     * What is saved or written on a page: a value that cannot be used is left out, the form still shows.
     *
     * @param array<mixed> $given
     */
    public static function from(array $given): self
    {
        $values = [];
        foreach (self::names() as $name) {
            $value = isset($given[$name]) ? self::clean($name, $given[$name]) : null;
            if ($value !== null && $value !== '') {
                $values[$name] = $value;
            }
        }

        return new self($values);
    }

    /**
     * What someone is saving: a wrong value is refused by name.
     *
     * @param array<mixed> $given
     * @throws \InvalidArgumentException
     */
    public static function checked(array $given): self
    {
        foreach ($given as $name => $value) {
            if (!in_array($name, self::names(), true)) {
                throw new \InvalidArgumentException("Unknown design setting: '{$name}'.");
            }
            $isList = is_array($value) && $name === 'hide' && array_diff($value, self::HIDEABLE) === [];
            if ($value !== null && $value !== '' && !$isList && ($name === 'hide' || self::clean($name, $value) === null)) {
                throw new \InvalidArgumentException("Design setting '{$name}' has a value that cannot be used.");
            }
        }

        return self::from($given);
    }

    /** These settings where they are set, and those of the preset for the rest. */
    public function over(self $preset): self
    {
        return new self($this->values + $preset->values);
    }

    /** @return array<string, string|list<string>> only what is set */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * The settings with their names and choices, for the screens where people change them.
     *
     * @return list<array{name: string, group: string, type: string, label: string, help?: string, placeholder?: string, options?: list<array{value: string, label: string, colors?: list<string>, retired?: true}>}>
     */
    public static function describe(): array
    {
        $option = static fn (string $value, string $label): array => ['value' => $value, 'label' => $label];

        // Paper, ink and main color of a look, for its sample. A retired one is shown only where it is chosen.
        $looks = [];
        foreach (FormLooks::all() as $name => $look) {
            $start   = self::from($look['values']);
            $looks[] = $option($name, $look['label']) + [
                'colors' => [
                    $start->text('background_color') ?: '#ffffff',
                    $start->text('text_color') ?: '#1f2937',
                    $start->text('color'),
                ],
            ] + ($look['retired'] ? ['retired' => true] : []);
        }

        return [
            [
                'name' => 'look', 'group' => 'layout', 'type' => 'choice', 'label' => __('Look', 'minpin'),
                'help' => __('A starting point: colors, corners and buttons can be changed below.', 'minpin'),
                'options' => $looks,
            ],
            [
                'name' => 'layout', 'group' => 'layout', 'type' => 'choice', 'label' => __('Steps', 'minpin'),
                'options' => [
                    $option('steps', __('One at a time', 'minpin')),
                    $option('summary', __('One at a time, the booking on the side', 'minpin')),
                    $option('accordion', __('All in one column, opening in turn', 'minpin')),
                ],
            ],
            [
                'name' => 'density', 'group' => 'layout', 'type' => 'choice', 'label' => __('Size', 'minpin'),
                'help' => __('Compact fits a sidebar or a footer.', 'minpin'),
                'options' => [$option('compact', __('Compact', 'minpin')), $option('regular', __('Regular', 'minpin')), $option('spacious', __('Spacious', 'minpin'))],
            ],
            [
                'name' => 'width', 'group' => 'layout', 'type' => 'choice', 'label' => __('Width', 'minpin'),
                'options' => [
                    $option('narrow', __('Narrow', 'minpin')),
                    $option('regular', __('Regular', 'minpin')),
                    $option('wide', __('Wide', 'minpin')),
                    $option('full', __('All the space there is', 'minpin')),
                ],
            ],
            [
                'name' => 'open', 'group' => 'layout', 'type' => 'choice', 'label' => __('Where the form opens', 'minpin'),
                'options' => [$option('page', __('On the page', 'minpin')), $option('popup', __('In a window, by a button', 'minpin'))],
            ],
            ['name' => 'button_text', 'group' => 'layout', 'type' => 'text', 'label' => __('Text of the button that opens the window', 'minpin'), 'placeholder' => __('Book now', 'minpin')],
            [
                'name' => 'service_view', 'group' => 'layout', 'type' => 'choice', 'label' => __('Services', 'minpin'),
                'options' => [$option('list', __('List', 'minpin')), $option('tiles', __('Tiles with pictures', 'minpin'))],
            ],
            [
                'name' => 'choices', 'group' => 'layout', 'type' => 'choice', 'label' => __('Employees, locations and categories', 'minpin'),
                'options' => [$option('cards', __('All in view', 'minpin')), $option('dropdown', __('Drop-down lists', 'minpin'))],
            ],
            [
                'name' => 'calendar', 'group' => 'layout', 'type' => 'choice', 'label' => __('Calendar', 'minpin'),
                'options' => [$option('month', __('Month', 'minpin')), $option('week', __('Week in one row', 'minpin'))],
            ],
            ['name' => 'title', 'group' => 'texts', 'type' => 'text', 'label' => __('Form title', 'minpin'), 'placeholder' => __('No title', 'minpin')],
            ['name' => 'label_service', 'group' => 'texts', 'type' => 'text', 'label' => __('Service', 'minpin'), 'placeholder' => __('Choose a Service', 'minpin')],
            ['name' => 'label_category', 'group' => 'texts', 'type' => 'text', 'label' => __('Category', 'minpin'), 'placeholder' => __('Category', 'minpin')],
            ['name' => 'label_employee', 'group' => 'texts', 'type' => 'text', 'label' => __('Employee', 'minpin'), 'placeholder' => __('Employee', 'minpin')],
            ['name' => 'label_location', 'group' => 'texts', 'type' => 'text', 'label' => __('Location', 'minpin'), 'placeholder' => __('Location', 'minpin')],
            ['name' => 'label_date', 'group' => 'texts', 'type' => 'text', 'label' => __('Date and time', 'minpin'), 'placeholder' => __('Pick Date & Time', 'minpin')],
            [
                'name' => 'hide', 'group' => 'fields', 'type' => 'list', 'label' => __('Hidden choices', 'minpin'),
                'help' => __('The service can be hidden only when it is pre-selected.', 'minpin'),
                'options' => [
                    $option('service', __('Hide the service', 'minpin')),
                    $option('category', __('Hide the category', 'minpin')),
                    $option('employee', __('Hide the employee', 'minpin')),
                    $option('location', __('Hide the location', 'minpin')),
                ],
            ],
            ['name' => 'color', 'group' => 'look', 'type' => 'color', 'label' => __('Main color', 'minpin')],
            ['name' => 'background_color', 'group' => 'look', 'type' => 'color', 'label' => __('Background color', 'minpin')],
            ['name' => 'text_color', 'group' => 'look', 'type' => 'color', 'label' => __('Text color', 'minpin')],
            [
                'name' => 'font', 'group' => 'look', 'type' => 'choice', 'label' => __('Font', 'minpin'),
                'options' => [
                    $option('system', __('Font of the device', 'minpin')),
                    $option('site', __('Font of the website', 'minpin')),
                    $option('serif', __('With serifs', 'minpin')),
                ],
            ],
            [
                'name' => 'font_family', 'group' => 'look', 'type' => 'text', 'label' => __('Another font', 'minpin'),
                'help' => __('The name of a font your website already loads, like Lora.', 'minpin'),
            ],
            [
                'name' => 'corners', 'group' => 'look', 'type' => 'choice', 'label' => __('Corners', 'minpin'),
                'options' => [$option('square', __('Square', 'minpin')), $option('rounded', __('Rounded', 'minpin')), $option('round', __('Very round', 'minpin'))],
            ],
            [
                'name' => 'button_style', 'group' => 'look', 'type' => 'choice', 'label' => __('Buttons', 'minpin'),
                'options' => [$option('filled', __('Filled', 'minpin')), $option('outline', __('Outline', 'minpin'))],
            ],
            [
                'name' => 'button_shape', 'group' => 'look', 'type' => 'choice', 'label' => __('Button corners', 'minpin'),
                'options' => [$option('square', __('Square', 'minpin')), $option('rounded', __('Rounded', 'minpin')), $option('pill', __('Fully round', 'minpin'))],
            ],
            [
                'name' => 'button_width', 'group' => 'look', 'type' => 'choice', 'label' => __('Button width', 'minpin'),
                'options' => [$option('auto', __('As wide as its text', 'minpin')), $option('full', __('Full width', 'minpin'))],
            ],
        ];
    }

    /** @return array<string, string> what the form shows in place of its own texts */
    public function labels(): array
    {
        $labels = [];
        foreach (self::TEXTS as $name) {
            if (isset($this->values[$name])) {
                $labels[str_replace('label_', '', $name)] = $this->text($name);
            }
        }

        return $labels;
    }

    /** @return list<string> */
    public function hidden(): array
    {
        return (array) ($this->values['hide'] ?? []);
    }

    /** @return array<string, string> what the form is told about its view; only what is set */
    public function view(): array
    {
        $view = array_filter(array_intersect_key($this->withLook()->values, array_flip(self::VIEW)), 'is_string');
        // Its plugin is switched off: the form shows in the usual look, and the choice stays saved.
        if (isset($view['look']) && FormLooks::find($view['look']) === null) {
            unset($view['look']);
        }

        return $view;
    }

    /** CSS variables of the form (styles/variables.css); '' when it keeps its own look. */
    public function style(): string
    {
        return $this->withLook()->variables();
    }

    /** With what the look sets where the owner has not chosen. */
    private function withLook(): self
    {
        $start = FormLooks::values($this->text('look'));

        return $start === [] ? $this : $this->over(self::from($start));
    }

    private function variables(): string
    {
        $vars = $this->colors();
        if ($this->text('button_style') === 'outline') {
            $vars['button-bg']     = 'transparent';
            $vars['button-text']   = 'var(--baf-primary-text)';
            $vars['button-hover']  = 'var(--baf-primary-light)';
            $vars['button-border'] = 'var(--baf-primary-text)';
        }
        if ($this->text('corners') !== '') {
            [$vars['radius'], $vars['radius-lg']] = self::RADII[$this->text('corners')];
        }
        $vars['button-radius'] = ['square' => '0', 'rounded' => '6px', 'pill' => '999px'][$this->text('button_shape')] ?? '';
        $vars['button-width']  = $this->text('button_width') === 'full' ? '100%' : '';
        $vars['font']          = $this->text('font_family') !== ''
            ? self::fontNames($this->text('font_family'))
            : (['site' => 'inherit', 'serif' => 'Georgia,"Times New Roman",serif'][$this->text('font')] ?? '');

        $css = '';
        foreach (array_filter($vars, static fn (string $value): bool => $value !== '') as $name => $value) {
            $css .= "--baf-{$name}:{$value};";
        }

        return $css;
    }

    /** @return list<string> */
    private static function names(): array
    {
        return [...self::TEXTS, 'hide', ...self::COLORS, 'font_family', 'look', ...array_keys(self::CHOICES)];
    }

    /** @return string|list<string>|null null: it cannot be used */
    private static function clean(string $name, mixed $value): string|array|null
    {
        if ($name === 'hide') {
            // A shortcode writes hide="category,employee".
            $names = is_string($value) ? explode(',', $value) : (array) $value;
            $names = array_map(static fn (mixed $one): string => is_string($one) ? strtolower(trim($one)) : '', $names);

            return array_values(array_intersect(self::HIDEABLE, $names));
        }
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim(wp_strip_all_tags((string) $value));
        if (in_array($name, self::TEXTS, true)) {
            return mb_substr($text, 0, 200);
        }
        if (in_array($name, self::COLORS, true)) {
            return FormColor::parse($text)?->hex();
        }
        if ($name === 'font_family') {
            return preg_match(self::FONT_NAMES, $text) === 1 ? $text : null;
        }

        if ($name === 'look') {
            return FormLooks::isName($text) ? $text : null;
        }

        return in_array($text, self::CHOICES[$name], true) ? $text : null;
    }

    private function text(string $name): string
    {
        $value = $this->values[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    private static function fontNames(string $list): string
    {
        $kinds = ['serif', 'sans-serif', 'monospace', 'cursive', 'system-ui'];
        $names = array_filter(array_map('trim', explode(',', $list)), static fn (string $name): bool => $name !== '');

        return implode(',', array_map(
            static fn (string $name): string => in_array($name, $kinds, true) ? $name : '"' . $name . '"',
            [...$names, 'sans-serif'],
        ));
    }

    /**
     * Every colour of the form follows from the three that are set, so that text stays readable.
     *
     * @return array<string, string>
     */
    private function colors(): array
    {
        $page  = FormColor::parse($this->text('background_color'));
        $ink   = FormColor::parse($this->text('text_color'));
        $main  = FormColor::parse($this->text('color'));
        $white = new FormColor(255, 255, 255);
        $back  = $page ?? $white;
        $vars  = [];

        if ($page !== null || $ink !== null) {
            $text       = ($ink ?? $back->textOn())->readableOn($back);
            $error      = new FormColor(185, 28, 28);
            $success    = new FormColor(21, 128, 61);
            $errorBox   = $back->mix($error, 0.08);
            $successBox = $back->mix($success, 0.08);
            $vars       = [
                'surface'       => $page !== null ? $page->hex() : '',
                'bg'            => $back->hex(),
                'bg-muted'      => $back->mix($text, 0.05)->hex(),
                'text'          => $text->hex(),
                'text-muted'    => $text->mix($back, 0.3)->readableOn($back->mix($text, 0.05))->hex(),
                'border'        => $text->mix($back, 0.75)->hex(),
                'error'         => $error->readableOn($errorBox)->hex(),
                'error-light'   => $errorBox->hex(),
                'success'       => $success->readableOn($successBox)->hex(),
                'success-light' => $successBox->hex(),
                'arrow'         => self::arrow($text),
                'scheme'        => $back->isDark() ? 'dark' : 'light',
            ];
        }
        if ($main !== null || $page !== null) {
            $main  ??= new FormColor(35, 128, 63);
            $light   = $main->mix($back, 0.88);
            $vars   += [
                'primary'       => $main->hex(),
                'primary-hover' => $main->mix(new FormColor(0, 0, 0), 0.2)->hex(),
                'primary-light' => $light->hex(),
                'primary-text'  => $main->readableOn($light)->hex(),
                'border-focus'  => $main->readableOn($back)->hex(),
                'on-primary'    => $main->textOn()->hex(),
            ];
        }

        return $vars;
    }

    /** The arrow of a select, in the colour of the text. */
    private static function arrow(FormColor $color): string
    {
        return 'url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'none\' stroke=\''
            . rawurlencode($color->hex())
            . '\' stroke-width=\'1.75\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'m4 6 4 4 4-4\'/%3E%3C/svg%3E")';
    }
}
