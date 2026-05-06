<?php

namespace App\Support;

final class BidderMask
{
    public static function label(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return 'Bidder';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }
        $last = array_pop($parts);
        $initial = mb_strtoupper(mb_substr($last, 0, 1));

        return implode(' ', $parts).' '.$initial.'.';
    }
}
