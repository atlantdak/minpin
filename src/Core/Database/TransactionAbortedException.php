<?php

declare(strict_types=1);

namespace MinPin\Core\Database;

/**
 * Carries a WP_Error out of a nested TransactionRunner::runUnlessError() call up to
 * the outermost call, which rolls the transaction back.
 */
final class TransactionAbortedException extends \RuntimeException
{
    public function __construct(public readonly \WP_Error $error)
    {
        parent::__construct('Transaction aborted: ' . $error->get_error_code());
    }
}
