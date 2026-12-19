<?php

namespace SimpleSent;

/** @internal URL helpers. */
final class Segment
{
    public static function of(string $value): string
    {
        // `.` and `..` survive encoding and would change which endpoint the URL points at.
        if ($value === '' || $value === '.' || $value === '..') {
            throw new \InvalidArgumentException('Invalid id: '.json_encode($value));
        }

        return rawurlencode($value);
    }

    public static function query(array $params): string
    {
        $params = array_filter($params, fn ($v) => $v !== null && $v !== false);

        return $params ? '?'.http_build_query($params) : '';
    }
}
