<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormFields;

use MinPin\Core\Addons\AddonHook;

/**
 * A question answered with files. The form sends each chosen file to the route of the add-on at
 * once and gets a key for it; the answer is the list of keys. MinPin never keeps the files.
 */
final class FileRules
{
    /** @param array<string, string> $accept what the "accept" of a file input takes, by the name shown to people */
    private function __construct(
        private readonly array $accept,
        private readonly int $maxSize,
        private readonly int $maxFiles,
        private readonly string $upload,
        private readonly \Closure $check,
    ) {
    }

    /**
     * Null when the add-on declared them wrongly.
     *
     * @param array<string, mixed> $definition
     */
    public static function of(array $definition): ?self
    {
        $accept = $definition['accept'] ?? null;
        $upload = $definition['upload'] ?? null;
        $check  = $definition['check'] ?? null;
        $size   = $definition['max_size'] ?? null;
        $files  = $definition['max_files'] ?? 1;
        if (!is_array($accept) || $accept === [] || array_filter($accept, 'is_string') !== $accept
            || !is_string($upload) || preg_match('#^(/[a-z0-9_-]+)+$#D', $upload) !== 1
            || !is_callable($check)
            || !is_int($size) || $size < 1
            || !is_int($files) || $files < 1
        ) {
            return null;
        }

        return new self($accept, $size, $files, $upload, $check(...));
    }

    /**
     * @param string $field for the log
     * @return array{list<string>|null, string|null} the keys and what is wrong with them
     */
    public function check(mixed $sent, string $field): array
    {
        $again = __('Attach the file again', 'minpin');
        $keys  = $sent ?? [];
        $right = is_array($keys) ? array_filter($keys, static fn (mixed $key): bool => is_string($key) && preg_match('/^[\w-]{16,128}$/D', $key) === 1) : null;
        if ($right !== $keys || count(array_unique($right)) !== count($keys)) {
            return [null, $again];
        }
        if ($keys === []) {
            return [null, null];
        }
        if (count($keys) > $this->maxFiles) {
            /* translators: %d: number of files. */
            return [null, sprintf(__('Too many files. The limit is %d.', 'minpin'), $this->maxFiles)];
        }
        try {
            $problem = ($this->check)(array_values($keys));
        } catch (\Throwable $e) {
            AddonHook::report(FormFields::FILTER . " check of {$field}", $e);
            $problem = $again;
        }

        return $problem === null ? [array_values($keys), null] : [null, is_string($problem) ? $problem : $again];
    }

    /** @return array<string, mixed> for the scripts of the form */
    public function toArray(): array
    {
        return [
            'types'     => array_map('strval', array_keys($this->accept)),
            'accept'    => implode(',', $this->accept),
            // PHP drops a larger file before the add-on sees it.
            'max_size'  => min($this->maxSize, wp_max_upload_size()),
            'max_files' => $this->maxFiles,
            'upload'    => $this->upload,
        ];
    }
}
