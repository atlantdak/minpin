<?php

declare(strict_types=1);

namespace MinPin\Core\Database;

/**
 * Thrown by TransactionRunner when the transaction COMMITTED and an after-commit callback
 * failed. $result is what the committed callback returned; the original failure is
 * getPrevious(). Callers must treat the write as committed.
 */
final class AfterCommitException extends \RuntimeException
{
    public function __construct(public readonly mixed $result, \Throwable $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
    }
}
