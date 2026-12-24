<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

use PhoneAdvisor\Offers;
use PhoneAdvisor\Robots;

/** Reads shop pages slowly, under our own name, and only where the shop's robots.txt allows it. */
final class Fetcher
{
    public const BOT = 'PhoneAdvisorBot';
    public const GAP = 5;
    private const MAX_BYTES = 3 * MB_IN_BYTES;

    /** @var array<string, float> the time of the last request to each host */
    private array $last = [];
    private float $before = 0.0;

    /** @param ?\Closure(): float $clock @param ?\Closure(float): void $sleep replaced in tests */
    public function __construct(private ?\Closure $clock = null, private ?\Closure $sleep = null)
    {
        $this->clock ??= fn (): float => microtime(true);
        $this->sleep ??= fn (float $seconds) => usleep((int) ($seconds * 1000000));
    }

    public function now(): float
    {
        return ($this->clock)();
    }

    /** Keeps the pause when a new run starts right after another one. */
    public function lastRun(float $time): void
    {
        $this->before = $time;
    }

    /** Seconds until this host may be asked again. */
    public function wait(string $url): float
    {
        return max(0.0, ($this->last[(string) parse_url($url, PHP_URL_HOST)] ?? $this->before) + self::GAP - $this->now());
    }

    /** @throws FetchStopped|FetchFailed */
    public function get(string $url): string
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || !in_array(preg_replace('/^www\./', '', $host), array_column(Offers::SHOPS, 'site'), true)) {
            throw new FetchFailed('not a shop address');
        }
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? "?{$parts['query']}" : '');
        if (!Robots::allows($this->robots($host), self::BOT, $path)) {
            throw new FetchFailed('robots.txt does not allow this page');
        }
        [$code, $body, $challenge] = $this->request($url);
        if ($challenge || preg_match('/<title>[^<]*(just a moment|attention required|are you a robot|captcha|access denied)/i', $body)) {
            throw new FetchStopped('the shop asks for a robot check');
        }
        if ($code !== 200) {
            // A moved page may now show another phone, so its price is not taken.
            throw new FetchFailed(in_array($code, [301, 302, 303, 307, 308], true) ? 'the page has moved' : "the shop answered $code");
        }
        if (strlen($body) >= self::MAX_BYTES) {
            throw new FetchFailed('the page is too big');
        }
        return $body;
    }

    private function robots(string $host): string
    {
        $key = 'phone_advisor_robots_' . md5($host);
        $file = get_transient($key);
        if (is_string($file)) {
            return $file;
        }
        try {
            [$code, $file] = $this->request("https://$host/robots.txt");
        } catch (FetchFailed $e) {
            throw new FetchStopped("robots.txt: {$e->getMessage()}");
        }
        if ($code === 404 || $code === 410) {
            $file = '';
        } elseif ($code !== 200) {
            throw new FetchStopped("robots.txt answered $code");
        }
        set_transient($key, $file, 12 * HOUR_IN_SECONDS);
        return $file;
    }

    /** @return array{int, string, bool} status, body, and whether a robot check was shown */
    private function request(string $url): array
    {
        $wait = $this->wait($url);
        if ($wait > 0) {
            ($this->sleep)($wait);
        }
        $response = wp_remote_get($url, [
            'timeout' => 20, 'redirection' => 0, 'limit_response_size' => self::MAX_BYTES,
            'user-agent' => self::BOT . '/1.0 (+' . home_url('/') . ')', 'headers' => ['Accept' => 'text/html,text/plain'],
        ]);
        $this->last[(string) parse_url($url, PHP_URL_HOST)] = $this->now();
        if (is_wp_error($response)) {
            throw new FetchFailed('no answer: ' . $response->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if (in_array($code, [401, 403, 429], true)) {
            throw new FetchStopped("the shop answered $code");
        }
        return [$code, wp_remote_retrieve_body($response), wp_remote_retrieve_header($response, 'cf-mitigated') === 'challenge'];
    }
}
