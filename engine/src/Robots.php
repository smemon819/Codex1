<?php
declare(strict_types=1);

namespace PhoneAdvisor;

/** Reads robots.txt the way search engines do: the longest matching rule wins, and rules for our own name replace those for everyone. */
final class Robots
{
    public static function allows(string $file, string $bot, string $path): bool
    {
        $rules = [];
        $names = [];
        $open = false;
        foreach (preg_split('/\R/', $file) as $line) {
            if (!preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*(.*?)\s*(?:#.*)?$/i', $line, $m)) {
                continue;
            }
            $word = strtolower($m[1]);
            if ($word === 'user-agent') {
                // Names on lines that follow each other share the rules below them.
                $names = $open ? [...$names, strtolower($m[2])] : [strtolower($m[2])];
                $open = true;
                foreach ($names as $name) {
                    $rules[$name] ??= [];
                }
                continue;
            }
            $open = false;
            foreach ($m[2] === '' ? [] : $names as $name) {
                $rules[$name][] = [$word === 'allow', $m[2]];
            }
        }
        $allowed = true;
        $longest = -1;
        foreach ($rules[strtolower($bot)] ?? $rules['*'] ?? [] as [$allow, $rule]) {
            $end = str_ends_with($rule, '$');
            $pattern = str_replace('\*', '.*', preg_quote($end ? substr($rule, 0, -1) : $rule, '~'));
            $length = strlen($rule);
            if (($length > $longest || ($length === $longest && $allow)) && preg_match("~^$pattern" . ($end ? '$' : '') . '~', $path)) {
                [$allowed, $longest] = [$allow, $length];
            }
        }
        return $allowed;
    }
}
