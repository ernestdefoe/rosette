<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

/** Database values as ints: drivers return ids and counts as strings or ints depending on the database. */
final class Ids
{
    /**
     * @param iterable<mixed> $values
     * @return list<int>
     */
    public static function list(iterable $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_numeric($value)) {
                $out[] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * @param iterable<mixed, mixed> $values
     * @return array<int, int>
     */
    public static function map(iterable $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if (is_numeric($key) && is_numeric($value)) {
                $out[(int) $key] = (int) $value;
            }
        }

        return $out;
    }

    /**
     * @param iterable<mixed> $values
     * @return list<string>
     */
    public static function strings(iterable $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                $out[] = $value;
            }
        }

        return $out;
    }

    public static function one(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
