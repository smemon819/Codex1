<?php
// Prepares a throwaway site for admin.js: 110 live phones, one waiting change, one Editor. Run with: wp eval-file plugin/tests/admin-setup.php <site.json>
use PhoneAdvisor\Wp\Store;

if (!defined('PHONE_ADVISOR_TODAY')) {
    WP_CLI::error('This is not a test site. PHONE_ADVISOR_TODAY is not set.');
}
if (Store::all() || Store::changes('held')) {
    WP_CLI::error('Use a fresh test site. This one already has phones.');
}
$today = new DateTimeImmutable(PHONE_ADVISOR_TODAY);
foreach (json_decode(file_get_contents($args[0]), true) as $row) {
    Store::propose($row, $today);
    Store::approveLatest($row['id']);
    if ($row['id'] === 'redmi-note-15') {
        $row['variants'][0]['offers'][0]['price'] = 60000;
        $row['text']['en']['buy'] = '<script>document.title = "hacked"</script>';
        Store::propose($row, $today);
    }
}
username_exists('editor') || wp_insert_user(['user_login' => 'editor', 'user_pass' => 'test', 'role' => 'editor', 'user_email' => 'editor@example.com']);
WP_CLI::success(Store::countHeld() . ' change waiting');
