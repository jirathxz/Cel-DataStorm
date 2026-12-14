<?php
/**
 * DATASTORM · PHP 5.6.33 Compatibility Polyfills
 */
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        $needle = (string) $needle;
        return $needle === '' || strpos((string) $haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        $needle = (string) $needle;
        return $needle === '' || strncmp((string) $haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        $haystack = (string) $haystack;
        $needle = (string) $needle;
        if ($needle === '') return true;
        $len = strlen($needle);
        return strlen($haystack) >= $len && substr($haystack, -$len) === $needle;
    }
}
if (!function_exists('intdiv')) {
    function intdiv($a, $b) {
        $a = (int) $a;
        $b = (int) $b;
        if ($b === 0) {
            throw new Exception('Division by zero');
        }
        return ($a - ($a % $b)) / $b;
    }
}
if (!function_exists('random_bytes')) {
    function random_bytes($length) {
        $length = (int) $length;
        if ($length < 1) {
            return '';
        }
        if (function_exists('openssl_random_pseudo_bytes')) {
            $bytes = openssl_random_pseudo_bytes($length, $strong);
            if ($bytes !== false && strlen($bytes) === $length) {
                return $bytes;
            }
        }
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= chr(mt_rand(0, 255));
        }
        return $out;
    }
}
if (!function_exists('random_int')) {
    function random_int($min, $max) {
        return mt_rand((int) $min, (int) $max);
    }
}
if (!function_exists('array_key_first')) {
    function array_key_first($arr) {
        foreach ($arr as $k => $v) {
            return $k;
        }
        return null;
    }
}
if (!function_exists('array_key_last')) {
    function array_key_last($arr) {
        if (empty($arr)) return null;
        $keys = array_keys($arr);
        return end($keys);
    }
}
