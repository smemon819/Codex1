<?php
declare(strict_types=1);

namespace PhoneAdvisor\Tests;

use PhoneAdvisor\Robots;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RobotsTest extends TestCase
{
    #[DataProvider('rules')]
    public function testRules(string $file, string $path, bool $allowed): void
    {
        self::assertSame($allowed, Robots::allows($file, 'PhoneAdvisorBot', $path));
    }

    public static function rules(): array
    {
        $shop = "User-agent: BadBot\nUser-agent: Other\nDisallow: /\n\nUser-agent: *\nDisallow: *?\nDisallow: /account/\nAllow: /\nAllow: *?page=\n";
        return [
            'empty file' => ['', '/x', true],
            'empty rule allows' => ["User-agent: *\nDisallow:", '/x', true],
            'other bots are banned, we are not' => [$shop, '/mobiles/a', true],
            'query' => [$shop, '/mobiles/a?sort=1', false],
            'longer allow wins' => [$shop, '/mobiles?page=2', true],
            'folder' => [$shop, '/account/me', false],
            'all closed' => ["User-agent: *\nDisallow: /", '/x', false],
            'our own name is stronger than the star' => ["User-agent: *\nAllow: /\n\nUser-agent: phoneadvisorbot\nDisallow: /", '/x', false],
            'our own name is allowed' => ["User-agent: PhoneAdvisorBot\nAllow: /\n\nUser-agent: *\nDisallow: /", '/x', true],
            'end sign' => ["User-agent: *\nDisallow: /*.php$", '/a.php', false],
            'end sign, longer path' => ["User-agent: *\nDisallow: /*.php$", '/a.php/b', true],
            'comments, spaces and windows lines' => ["# hi\r\nUSER-AGENT : * # all\r\nDISALLOW : /x # no\r\n", '/x1', false],
            'equal length: allow wins' => ["User-agent: *\nDisallow: /a\nAllow: /a", '/a', true],
            'two groups for the star are joined' => ["User-agent: *\nDisallow: /a\n\nUser-agent: Z\nDisallow: /\n\nUser-agent: *\nDisallow: /b", '/b', false],
            'signs are not patterns' => ["User-agent: *\nDisallow: /a.b(", '/aXb(', true],
        ];
    }
}
