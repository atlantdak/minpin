<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

/**
 * A gateway whose signature is spread over several headers. Its handleWebhook() gets them as a
 * JSON object {name: value} instead of the single signature header.
 */
interface ReadsWebhookHeaders
{
    /** @return list<string> lower-case names */
    public function webhookHeaders(): array;
}
