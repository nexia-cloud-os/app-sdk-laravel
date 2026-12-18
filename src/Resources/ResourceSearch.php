<?php

declare(strict_types=1);

namespace Nexia\Resources;

/** Opt-in keyword matching for an already authorized list. */
final class ResourceSearch
{
    /** @return list<string> */
    public static function terms(?string $input): array
    {
        $input = trim($input ?? '');
        $terms = [];
        $buffer = '';
        $quoted = false;
        $length = strlen($input);
        for ($i = 0; $i < $length; $i++) {
            $char = $input[$i];
            if ($char === '"' && ($quoted || strpos($input, '"', $i + 1) !== false)) {
                $quoted = ! $quoted;
                continue;
            }
            $comma = $char === ',' && ! ($i && ctype_digit($input[$i - 1]) && ctype_digit($input[$i + 1] ?? ''));
            if (! $quoted && ($comma || ctype_space($char))) {
                if ($buffer !== '') {
                    $terms[] = $buffer;
                    $buffer = '';
                }
                continue;
            }
            $buffer .= $char;
        }
        if ($buffer !== '') {
            $terms[] = $buffer;
        }

        return array_values(array_unique($terms));
    }

    /** @param list<string> $terms
     *  @param list<string|null> $values
     */
    public static function matches(array $terms, array $values): bool
    {
        foreach ($terms as $term) {
            foreach ($values as $value) {
                if (mb_stripos((string) $value, $term) !== false) {
                    continue 2;
                }
            }

            return false;
        }

        return true;
    }
}
