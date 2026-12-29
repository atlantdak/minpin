<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Addons\AddonHook;

/** Gives a notification to its channel and writes that down in the history of the booking. */
final class NotificationSender
{
    public function __construct(
        private readonly EmailSender $email,
        private readonly EmailTexts $texts,
        private readonly EmailLocale $locale,
        private readonly ActivityLogger $activity,
    ) {
    }

    public function isOn(EmailDefinition $definition): bool
    {
        return $this->email->isOn($definition);
    }

    /** @return bool|null whether the channel took it; null when there is nothing to send */
    public function send(Email $email): ?bool
    {
        $id = $email->definition->channel;
        if ($id === NotificationChannels::EMAIL) {
            // Not every employee has an address.
            return $email->definition->audience === 'employee' && trim($email->employeeAddress) === '' ? null : $this->email->send($email);
        }
        $channel = $this->isOn($email->definition) ? NotificationChannels::ofAddons()[$id] ?? null : null;
        if ($channel === null) {
            return null;
        }

        try {
            $taken = $channel['send']($email, $this->locale->run(fn (): string => $this->texts->plain($email)));
        } catch (\Throwable $e) {
            AddonHook::report(NotificationChannels::FILTER . ' ' . $id, $e);
            $taken = false;
        }
        if ($taken !== null) {
            $this->activity->log('booking', (int) $email->booking->getId(), 'log_entry', new ActivityNote(
                $taken ? 'channel_sent' : 'channel_failed',
                ['email' => $email->definition->key, 'channel' => $channel['label'], 'audience' => $email->definition->audience],
            ));
        }

        return $taken === null ? null : (bool) $taken;
    }
}
