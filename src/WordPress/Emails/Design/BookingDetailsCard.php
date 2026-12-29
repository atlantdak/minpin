<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\WordPress\Emails\VisitTagValues;
use MinPin\WordPress\Emails\EmailFormat;

/**
 * What {reservations_details} becomes in the email design: a card with the chosen
 * rows for every reservation, or one sentence per reservation.
 */
final class BookingDetailsCard
{
    public function __construct(
        private readonly VisitTagValues $values,
        private readonly EmailFormat $format = new EmailFormat(),
    ) {
    }

    /**
     * @param list<Reservation> $reservations
     * @param string|null $currency of their booking; null → of the site
     * @param bool $withPrice without it: how many people come instead
     */
    public function render(array $reservations, EmailLook $look, bool $annotate = false, ?string $currency = null, bool $withPrice = true): string
    {
        $html = $look->design->string('design_details_layout') === 'list'
            ? $this->list($reservations, $look)
            : $this->card($reservations, $look, $currency, $withPrice);

        return $html === ''
            ? ''
            : '<div' . ($annotate ? ' data-minpin-block="details"' : '') . ' style="margin:0 0 16px">' . $html . '</div>';
    }

    /** @param list<Reservation> $reservations */
    private function card(array $reservations, EmailLook $look, ?string $currency, bool $withPrice): string
    {
        $tint   = $look->design->bool('design_details_tint');
        $border = $look->dark ? Hex::mix($look->card, '#ffffff', 0.12) : Hex::mix($look->card, '#000000', 0.08);
        $fill   = $tint ? Hex::mix($look->card, $look->accent, $look->dark ? 0.14 : 0.07) : $look->card;

        $groups = '';
        foreach ($reservations as $reservation) {
            $rows = $this->rows($reservation, $look, $currency, $withPrice);
            if ($rows === '') {
                continue;
            }
            $groups .= '<tr><td style="padding:14px 18px' . ($groups !== '' ? ';border-top:1px solid ' . $border : '') . '">'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table></td></tr>';
        }
        if ($groups === '') {
            return '';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $fill . '"'
            . ' style="border-collapse:separate;border-spacing:0;background-color:' . $fill . ';border:1px solid ' . $border
            . ';border-radius:' . min($look->design->int('design_card_radius'), 12) . 'px'
            . ($tint ? ';border-left:3px solid ' . $look->accent : '') . '">' . $groups . '</table>';
    }

    private function rows(Reservation $reservation, EmailLook $look, ?string $currency, bool $withPrice): string
    {
        // Already escaped.
        $names  = $this->values->forReservation($reservation);
        $start  = $reservation->getStart()->getLocal();
        $end    = $reservation->getEnd()->getLocal();

        $service = $names['{service_name}'];
        if ($service !== '') {
            $service .= ' · ' . $this->format->durationBetween($start, $end);
        }
        $price    = (float) $reservation->getPrice()->getAmount();
        $discount = min((float) $reservation->getDiscount()->getAmount(), $price);
        $values   = [
            'service'  => [__('Service', 'minpin'), $service],
            'when'     => [
                __('When', 'minpin'),
                $this->format->date($start) . '<br>' . $this->format->period($start, $end),
            ],
            'employee' => [__('With', 'minpin'), $names['{employee_name}']],
            'location' => [__('Where', 'minpin'), implode('<br>', array_filter([$names['{location_name}'], $this->values->addressOf($reservation)], 'strlen'))],
            'price'    => [__('Price', 'minpin'), $this->format->price($price, $currency)],
            // Without it the prices of a booking with a coupon do not add up to its total.
            'discount' => [__('Discount', 'minpin'), $discount > 0 ? '−' . $this->format->price($discount, $currency) : ''],
            'people'   => [__('People', 'minpin'), $reservation->getCapacity() > 1 ? (string) $reservation->getCapacity() : ''],
        ];
        $shown = $look->design->list('design_details_rows');
        if (!$withPrice) {
            $shown = array_diff($shown, ['price']);
        }
        // One line about several people: without it the price looks wrong and the customer in doubt.
        if ($shown !== []) {
            $shown = [...array_values(array_diff($shown, ['people'])), 'people'];
        }
        $after = array_search('price', $shown, true);
        if ($after !== false) {
            array_splice($shown, (int) $after + 1, 0, ['discount']);
        }

        $html = '';
        foreach ($shown as $row) {
            [$label, $value] = $values[$row];
            if ($value === '') {
                continue;
            }
            $top   = $html === '' ? 0 : 8;
            $html .= '<tr><td valign="top" width="84" style="width:84px;padding:' . $top . 'px 12px 0 0;'
                . $look->type($look->mutedText, $look->size(-2), 400, 1.65)
                . ';overflow-wrap:normal;word-break:normal">' . esc_html($label) . '</td>'
                . '<td valign="top" style="padding:' . $top . 'px 0 0;' . $look->type($look->text, $look->size(), 600)
                . ';' . EmailLook::WRAP . '">' . $value . '</td></tr>';
        }

        return $html;
    }

    /** @param list<Reservation> $reservations */
    private function list(array $reservations, EmailLook $look): string
    {
        $items = $this->items($reservations, 'margin:0 0 4px');

        return $items === ''
            ? ''
            : '<ul style="margin:0;padding:0 0 0 20px;' . $look->type($look->text, $look->size()) . '">' . $items . '</ul>';
    }

    /**
     * One <li> for every reservation: what HTML texts have between their <ul> and </ul>.
     *
     * @param list<Reservation> $reservations
     */
    public function items(array $reservations, string $style = ''): string
    {
        $items = '';
        foreach ($reservations as $reservation) {
            $names  = $this->values->forReservation($reservation);
            $start  = $reservation->getStart()->getLocal();
            $items .= ($style === '' ? '<li>' : '<li style="' . $style . '">') . strtr(esc_html($this->sentence($names)), [
                '{service_name}'      => $names['{service_name}'],
                '{employee_name}'     => $names['{employee_name}'],
                '{location_name}'     => $names['{location_name}'],
                '{reservation_date}'  => $this->format->date($start),
                '{start_buffer_time}' => $this->format->time($start),
                '{end_buffer_time}'   => $this->format->time($reservation->getEnd()->getLocal()),
            ]) . '</li>';
        }

        return $items;
    }

    /**
     * Leaves out what the reservation does not have.
     *
     * @param array<string, string> $names
     */
    private function sentence(array $names): string
    {
        $employee = $names['{employee_name}'] !== '';
        $location = $names['{location_name}'] !== '';

        return match (true) {
            $employee && $location => __('{service_name} with {employee_name} on {reservation_date} from {start_buffer_time} till {end_buffer_time} at {location_name}.', 'minpin'),
            $employee              => __('{service_name} with {employee_name} on {reservation_date} from {start_buffer_time} till {end_buffer_time}.', 'minpin'),
            $location              => __('{service_name} on {reservation_date} from {start_buffer_time} till {end_buffer_time} at {location_name}.', 'minpin'),
            default                => __('{service_name} on {reservation_date} from {start_buffer_time} till {end_buffer_time}.', 'minpin'),
        };
    }
}
