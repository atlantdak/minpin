<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Entities\Booking;

/**
 * What add-ons let staff do with a booking: a card of its own for each add-on on the page of the
 * booking. Described in docs/addons/extension-points.md. Asked only for a booking the viewer may
 * see; what else the viewer needs a right for, the add-on checks itself, here and in its route.
 *
 * Filter minpin_booking_actions: array<string, array{title: string, items: callable(Booking): list<array{
 *     label: string, status?: string, tone?: string,
 *     links?: list<array{label: string, url: string}>,
 *     buttons?: list<array{label: string, path: string, opens?: bool, file?: bool}>
 * }>}> by the name of the add-on. A button sends POST to its path inside minpin/v1; with "file" it
 * asks for the path with GET and saves the answer.
 */
final class AddonBookingActions
{
    public const FILTER = 'minpin_booking_actions';

    private const TONES = ['success', 'warning', 'error', 'info', 'neutral'];

    /** @return list<array{title: string, failed: bool, items: list<array<string, mixed>>}> without add-ons that have nothing to show */
    public static function of(Booking $booking): array
    {
        $cards = [];
        foreach (AddonHook::read(self::FILTER) ?? [] as $name => $entry) {
            $title = is_array($entry) ? ($entry['title'] ?? null) : null;
            if (!is_string($title) || !is_callable($entry['items'] ?? null)) {
                Log::error('MinPin: ' . self::FILTER . " has a wrong entry \"{$name}\"");
                continue;
            }
            try {
                $items = array_map(self::item(...), array_values($entry['items'](clone $booking)));
            } catch (\Throwable $e) {
                AddonHook::report(self::FILTER . " of {$name}", $e);
                $cards[] = ['title' => $title, 'failed' => true, 'items' => []];
                continue;
            }
            if ($items !== []) {
                $cards[] = ['title' => $title, 'failed' => false, 'items' => $items];
            }
        }

        return $cards;
    }

    /**
     * @param array<string, mixed> $item
     * @return array{label: string, status: string, tone: string, links: list<array{label: string, url: string}>, buttons: list<array{label: string, path: string, opens: bool, file: bool}>}
     */
    private static function item(array $item): array
    {
        $tone = $item['tone'] ?? '';

        return [
            'label'   => (string) $item['label'],
            'status'  => (string) ($item['status'] ?? ''),
            'tone'    => in_array($tone, self::TONES, true) ? $tone : 'neutral',
            // An address may come from another service: never "javascript:".
            'links'   => array_values(array_filter(
                array_map(static fn (array $link): array => ['label' => (string) $link['label'], 'url' => (string) $link['url']], $item['links'] ?? []),
                static fn (array $link): bool => preg_match('#^https?://#i', $link['url']) === 1,
            )),
            'buttons' => array_values(array_map(static fn (array $button): array => [
                'label' => (string) $button['label'],
                'path'  => '/' . ltrim((string) $button['path'], '/'),
                'opens' => (bool) ($button['opens'] ?? false),
                'file'  => (bool) ($button['file'] ?? false),
            ], $item['buttons'] ?? [])),
        ];
    }
}
