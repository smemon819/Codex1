<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Reads phones from a file made by engine/bin/export-site.php. */
final class Command
{
    /**
     * Imports phones. Every phone goes through the checker.
     *
     * ## OPTIONS
     *
     * <file>
     * : The JSON file.
     *
     * [--approve]
     * : Publish the held phones of this file. Use it only for phones a person has already checked.
     *
     * @param list<string> $args
     * @param array<string, bool> $options
     */
    public function __invoke(array $args, array $options): void
    {
        if (!is_readable($args[0])) {
            \WP_CLI::error("Cannot read {$args[0]}");
        }
        $rows = json_decode(file_get_contents($args[0]), true);
        if (!is_array($rows) || !array_is_list($rows)) {
            \WP_CLI::error('The file is not a list of phones');
        }
        $rejected = 0;
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : 'phone without id';
            ['decision' => $decision, 'reasons' => $reasons] = Store::propose($row, View::today());
            if ($decision === 'hold' && !empty($options['approve'])) {
                $decision = Store::approveLatest($id) ? 'approved' : 'hold';
            }
            $rejected += $decision === 'reject' ? 1 : 0;
            \WP_CLI::log("$decision  $id" . ($reasons ? '  (' . implode('; ', $reasons) . ')' : ''));
        }
        if ($rejected) {
            \WP_CLI::error("$rejected of " . count($rows) . ' phones were rejected');
        }
        \WP_CLI::success(count($rows) . ' phones read');
    }
}
