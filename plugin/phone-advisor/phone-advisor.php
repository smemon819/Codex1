<?php
/**
 * Plugin Name: Phone Advisor
 * Description: Phone pages, price comparison, filters and finder in English and Urdu.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 */
declare(strict_types=1);

defined('ABSPATH') || exit;

const PHONE_ADVISOR_VERSION = '0.1.0';
define('PHONE_ADVISOR_DIR', __DIR__);

spl_autoload_register(function (string $class): void {
    // The more specific prefix comes first.
    foreach (['PhoneAdvisor\\Wp\\' => '/src/', 'PhoneAdvisor\\' => '/engine/src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__ . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

register_activation_hook(__FILE__, function (): void {
    PhoneAdvisor\Wp\Store::install();
    PhoneAdvisor\Wp\Router::addRules();
    flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');
PhoneAdvisor\Wp\Router::register();
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('phone-advisor import', new PhoneAdvisor\Wp\Command());
}
