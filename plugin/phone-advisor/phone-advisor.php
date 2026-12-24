<?php
/**
 * Plugin Name: Phone Advisor
 * Description: Phone pages, price comparison, filters and finder in English and Urdu.
 * Version: 0.4.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 */
declare(strict_types=1);

defined('ABSPATH') || exit;

const PHONE_ADVISOR_VERSION = '0.4.0';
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

// WordPress does not run the activation hook when a plugin is updated, so tables and addresses follow the version number.
add_action('init', function (): void {
    if (get_option('phone_advisor_version') !== PHONE_ADVISOR_VERSION) {
        PhoneAdvisor\Wp\Store::install();
        // Starts the timer again after the plugin was switched off and on.
        PhoneAdvisor\Wp\Collector::switchOn(PhoneAdvisor\Wp\Collector::shopsOn());
        flush_rewrite_rules();
        update_option('phone_advisor_version', PHONE_ADVISOR_VERSION);
    }
}, 99);
foreach (['register_activation_hook', 'register_deactivation_hook'] as $hook) {
    $hook(__FILE__, function (): void {
        delete_option('phone_advisor_version');
        wp_clear_scheduled_hook(PhoneAdvisor\Wp\Collector::HOOK);
        // WordPress builds the address list again on the next visit.
        delete_option('rewrite_rules');
    });
}
PhoneAdvisor\Wp\Router::register();
PhoneAdvisor\Wp\Collector::register();
if (is_admin()) {
    PhoneAdvisor\Wp\Admin::register();
}
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('phone-advisor import', new PhoneAdvisor\Wp\Command());
    WP_CLI::add_command('phone-advisor collect', new PhoneAdvisor\Wp\CollectCommand());
}
