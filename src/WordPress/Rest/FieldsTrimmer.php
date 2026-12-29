<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

class FieldsTrimmer
{
    /**
     * @param array<string, mixed> $response
     * @param string[]             $paths    Dot-notation paths. Empty → no trim.
     * @return array<string, mixed>
     */
    public function trim(array $response, array $paths): array
    {
        if ($paths === []) {
            return $response;
        }

        // Group paths by top-level key: 'customer.name' → ['customer' => ['name']]
        $tree = [];
        foreach ($paths as $path) {
            $segments = explode('.', $path);
            $head = array_shift($segments);
            $tree[$head] = $tree[$head] ?? [];
            if ($segments !== []) {
                $tree[$head][] = implode('.', $segments);
            }
        }

        $out = [];
        foreach ($tree as $key => $subPaths) {
            if (!array_key_exists($key, $response)) {
                continue;
            }
            $value = $response[$key];
            if ($subPaths === []) {
                $out[$key] = $value;
                continue;
            }
            if (is_array($value)) {
                if ($this->isList($value)) {
                    $out[$key] = array_map(
                        fn($item) => is_array($item) ? $this->trim($item, $subPaths) : $item,
                        $value
                    );
                } else {
                    $out[$key] = $this->trim($value, $subPaths);
                }
            }
        }

        return $out;
    }

    /** @param array<mixed> $arr */
    private function isList(array $arr): bool
    {
        if ($arr === []) {
            return true;
        }
        return array_keys($arr) === range(0, count($arr) - 1);
    }
}
