<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

class IdentityHasher
{
    public function hash(?string $email, ?string $phoneE164): ?string
    {
        $e = $email ?? '';
        $p = $phoneE164 ?? '';
        if ($e === '' && $p === '') {
            return null;
        }
        return hash('sha256', $e . '|' . $p);
    }
}
