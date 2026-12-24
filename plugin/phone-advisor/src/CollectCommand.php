<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Runs the collector from the server's own timer. */
final class CollectCommand
{
    /**
     * Reads price and stock from the shops that are switched on. Each page is read once a night.
     *
     * ## OPTIONS
     *
     * [--seconds=<seconds>]
     * : Stop after this time, at most 600. The next run goes on from there.
     * ---
     * default: 240
     * ---
     *
     * [--pages=<pages>]
     * : Stop after this many pages.
     *
     * [--dry-run]
     * : Read the pages and say what would change, but save nothing.
     *
     * @param list<string> $args
     * @param array<string, string|bool> $options
     */
    public function prices(array $args, array $options): void
    {
        if (!Collector::shopsOn()) {
            \WP_CLI::error('No shop is switched on. Open Phone Advisor, Collector.');
        }
        $result = (new Collector(new Fetcher(), View::today()))->prices(max(1, (int) $options['seconds']), !empty($options['dry-run']), max(1, (int) ($options['pages'] ?? PHP_INT_MAX)), \WP_CLI::log(...));
        if ($result['busy']) {
            \WP_CLI::warning('Another run is working now.');
            return;
        }
        \WP_CLI::success("{$result['read']} pages read, {$result['failed']} failed, {$result['left']} left for tonight");
    }
}
