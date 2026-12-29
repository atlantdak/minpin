<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/** A gateway whose service waits for an answer of its own to a webhook, for example a signed one. */
interface AnswersWebhook
{
    /**
     * Asked after the event is recorded or found not to be ours; sent as JSON with the status 200.
     * After an error the service gets the usual error status instead, and should deliver again.
     *
     * @param string $rawBody the body handleWebhook() has verified
     * @return array<string, mixed>
     */
    public function webhookAnswer(string $rawBody): array;
}
