<?php
// Tests the nightly price job with made-up shop pages on a throwaway site. No real shop is asked: wp eval-file plugin/tests/collector.php <site.json>
use PhoneAdvisor\Tests\Pages;
use PhoneAdvisor\Wp\Collector;
use PhoneAdvisor\Wp\Fetcher;
use PhoneAdvisor\Wp\Store;

if (!defined('PHONE_ADVISOR_TODAY')) {
    WP_CLI::error('This is not a test site. PHONE_ADVISOR_TODAY is not set.');
}
if (Store::all() || Store::changes('held')) {
    WP_CLI::error('Use a fresh test site. This one already has phones.');
}
require dirname($args[0], 2) . '/tests/Pages.php';
$failed = 0;
$ok = function (string $name, bool $pass, mixed $seen = null) use (&$failed): void {
    $failed += $pass ? 0 : 1;
    WP_CLI::log(($pass ? 'ok    ' : 'FAIL  ') . $name . ($pass || $seen === null ? '' : '  ' . json_encode($seen)));
};
$add = function (array $rows): void {
    foreach ($rows as $row) {
        Store::propose($row, new DateTimeImmutable(PHONE_ADVISOR_TODAY));
        Store::approveLatest($row['id']);
    }
};
// The first 45 phones fit in one night. The rest come at the end, to test a list that does not.
$all = json_decode(file_get_contents($args[0]), true);
$add(array_slice($all, 0, 45));

// A clock that moves only when somebody sleeps or a page is read.
$now = 1000.0;
$fetcher = function () use (&$now): Fetcher {
    return new Fetcher(function () use (&$now): float { return $now; }, function (float $s) use (&$now): void { $now += $s; });
};

// The made-up shops: every page says what our data says, unless $change holds another answer for its address.
$asked = [];
$change = [];
$robots = "User-agent: *\nDisallow: /cart\n";
$pages = [];
$fill = function () use (&$pages): void {
    foreach (Store::all() as $row) {
        foreach ($row['variants'] as $size) {
            foreach ($size['offers'] as $offer) {
                $pages[$offer['url']][$size['variant']] = $offer;
            }
        }
    }
};
$fill();
$html = function (array $sizes): string {
    $shop = current($sizes)['shop'];
    $pta = current($sizes)['pta'] ? 'PTA Approved' : '';
    $colour = $rows = [];
    foreach ($sizes as $name => $o) {
        [$ram, $storage] = sscanf($name, '%dGB + %dGB');
        $in = $o['stock'] === 'in_stock';
        if ($shop === 'mega') {
            return Pages::mega("X-{$ram}GB-RAM-{$storage}GB-Storage-" . ($o['pta'] === false ? 'Non-PTA-Approved' : ($o['pta'] ? 'PTA-Approved' : 'New')), $o['price'], $in ? 'InStock' : 'OutOfStock');
        }
        if ($shop === 'shophive') {
            return Pages::shophive("X {$ram}GB {$storage}GB", (string) $o['price'], $in);
        }
        $colour["{$storage}gb - {$ram}gb ram"] = [number_format($o['price']), $in ? 'In Stock' : 'Out Of Stock', $in ? 3 : 0];
        $rows[] = [['size' => "{$ram}gb-{$storage}gb"], $o['price'], $in];
    }
    return $shop === 'priceoye' ? Pages::priceoye(['blue' => $colour], $pta) : Pages::woo($rows, $pta);
};
add_filter('pre_http_request', function (mixed $ignored, array $options, string $url) use (&$asked, &$change, &$robots, &$now, &$pages, $html): array|WP_Error {
    $asked[] = [$url, $now, $options];
    $answer = $change[$url] ?? (str_ends_with($url, '/robots.txt') ? $robots : (isset($pages[$url]) ? $html($pages[$url]) : 404));
    if ($answer instanceof WP_Error) {
        return $answer;
    }
    $now += 0.5;
    return ['response' => ['code' => is_int($answer) ? $answer : 200, 'message' => ''], 'headers' => [], 'body' => is_int($answer) ? '' : $answer, 'cookies' => []];
}, 10, 3);
$mails = [];
$mailWorks = true;
add_filter('pre_wp_mail', function (mixed $ignored, array $mail) use (&$mails, &$mailWorks): bool {
    $mails[] = $mail;
    return $mailWorks;
}, 10, 2);
$robotsAgain = function (): void {
    foreach (['priceoye.pk', 'www.mega.pk', 'techroid.com', 'www.shophive.com', 'advancetelecom.com.pk'] as $host) {
        delete_transient('phone_advisor_robots_' . md5($host));
    }
};
$get = function (string $url) use ($fetcher): string {
    try {
        return 'ok ' . strlen($fetcher()->get($url));
    } catch (RuntimeException $e) {
        return (new ReflectionClass($e))->getShortName() . ' ' . $e->getMessage();
    }
};
$urls = array_keys($pages);
$of = function (string $shop) use (&$pages): array {
    return array_keys(array_filter($pages, fn (array $sizes) => current($sizes)['shop'] === $shop));
};
$page = $of('priceoye')[0];

// Reading politely
$ok('a page is read', str_starts_with($get($page), 'ok'), $get($page));
$ok('robots.txt is read once', count(array_filter($asked, fn (array $a) => str_ends_with($a[0], 'robots.txt'))) === 1);
$ok('we use our own name', str_starts_with($asked[0][2]['user-agent'], 'PhoneAdvisorBot/1.0 (+http'), $asked[0][2]['user-agent']);
$ok('redirects are not followed', $asked[0][2]['redirection'] === 0);
foreach (['http://priceoye.pk/x', 'https://example.com/x', 'https://priceoye.pk.example.com/', 'https://user@priceoye.pk/x', 'https://priceoye.pk:8080/x', 'nothing'] as $bad) {
    $ok("refused: $bad", $get($bad) === 'FetchFailed not a shop address', $get($bad));
}
$ok('robots.txt is obeyed', $get('https://priceoye.pk/cart/1') === 'FetchFailed robots.txt does not allow this page');
foreach ([[301, 'FetchFailed the page has moved'], [404, 'FetchFailed the shop answered 404'], [500, 'FetchFailed the shop answered 500'], [401, 'FetchStopped the shop answered 401'], [403, 'FetchStopped the shop answered 403'], [429, 'FetchStopped the shop answered 429'],
    ['<title>Just a moment...</title>', 'FetchStopped the shop asks for a robot check'], [str_repeat('x', 3 * MB_IN_BYTES), 'FetchFailed the page is too big'], [new WP_Error('x', 'timed out'), 'FetchFailed no answer: timed out']] as [$answer, $want]) {
    $change = [$page => $answer];
    $ok($want, $get($page) === $want, $get($page));
}
$change = [];
foreach ([[500, 'FetchStopped'], [new WP_Error('x', 'timed out'), 'FetchStopped'], [404, 'ok'], ["User-agent: *\nDisallow: /", 'FetchFailed']] as [$answer, $want]) {
    $robotsAgain();
    $robots = $answer;
    $ok('robots.txt ' . (is_scalar($answer) ? strtok((string) $answer, "\n") : 'with no answer') . ": $want", str_starts_with($get($page), $want), $get($page));
}
$robots = "User-agent: *\nDisallow: /cart\n";
$robotsAgain();

// The nightly job
$run = fn (string $date, int $seconds = 600, bool $dry = false, int $limit = PHP_INT_MAX): array => (new Collector($fetcher(), new DateTimeImmutable($date)))->prices($seconds, $dry, $limit);
$asked = [];
$ok('no shop is read before the owner switches one on', $run('2026-12-25')['read'] === 0 && $asked === []);
Collector::switchOn(['priceoye', 'mega', 'techroid', 'shophive', 'advance', 'daraz']);
$ok('five shops are on, unknown ones are ignored', count(Collector::shopsOn()) === 5 && wp_next_scheduled(Collector::HOOK) !== false);
$before = [Store::all(), get_option('phone_advisor_collector')];
$result = $run('2026-12-25', 600, true, 10);
$ok('a trial run reads and saves nothing', $result['read'] === 10 && [Store::all(), get_option('phone_advisor_collector')] === $before, $result);

$asked = [];
$history = count(Store::changes('published', 500));
$start = $now;
$parts = [];
do {
    $parts[] = $result = $run('2026-12-25', 60);
} while ($result['left'] && count($parts) < 20);
$read = array_count_values(array_column(array_filter($asked, fn (array $a) => !str_ends_with($a[0], 'robots.txt')), 0));
$ok('several short runs read every page once', count($parts) > 1 && count($read) === count($urls) && max($read) === 1 && array_sum(array_column($parts, 'read')) === count($urls), $parts);
$ok('an unchanged night changes only dates: ' . count(Store::all()) . ' phones, 0 waiting, 0 history', Store::countHeld() === 0 && count(Store::changes('published', 500)) === $history);
$dates = [];
foreach (Store::all() as $row) {
    foreach ($row['variants'] as $size) {
        array_push($dates, ...array_column($size['offers'], 'checked'));
    }
}
$ok('every price has the new date', array_unique($dates) === ['2026-12-25'], array_count_values($dates));
$gaps = [];
$last = [];
foreach ($asked as [$url, $time]) {
    $host = parse_url($url, PHP_URL_HOST);
    if (isset($last[$host])) {
        $gaps[] = $time - $last[$host];
    }
    $last[$host] = $time;
}
$ok('at least 5 seconds between two pages of a shop, also between runs', min($gaps) >= 5, min($gaps));
WP_CLI::log(sprintf('      %d pages in %d runs, %d seconds on the clock', count($read), count($parts), $now - $start));
$ok('the same night is not read twice', $run('2026-12-25')['read'] === 0);

// A night with changes and faults
$first = $of('priceoye');
$sizes = $pages[$first[0]];
$key = array_key_first(array_filter($sizes, fn (array $o) => $o['stock'] === 'in_stock'));
$find = function (string $url, string $size): array {
    foreach (Store::all() as $row) {
        foreach ($row['variants'] as $v) {
            foreach ($v['offers'] as $o) {
                if ($o['url'] === $url && $v['variant'] === $size) {
                    return $o;
                }
            }
        }
    }
    return [];
};
$old = $sizes[$key]['price'];
$pages[$first[0]][$key]['price'] = $old - 100;
$change = [$first[1] => 404, $first[2] => '<html>new design</html>', $of('mega')[3] => 429];
$result = $run('2026-12-26');
$state = Collector::state();
$ok('a changed price is live', $find($first[0], $key)['price'] === $old - 100 && $find($first[0], $key)['checked'] === '2026-12-26');
$ok('a broken page is reported and keeps its old date', $state['shops']['priceoye']['failed'] === 2 && $find($first[1], array_key_first($pages[$first[1]]))['checked'] === '2026-12-25', $state['shops']['priceoye']);
$ok('429 stops this shop for the night, not the others', $state['shops']['mega']['stopped'] === 'the shop answered 429' && $state['shops']['mega']['read'] < count($of('mega')) && $state['shops']['shophive']['read'] === count($of('shophive')) && $result['left'] === 0);
$ok('a stopped shop is not asked again that night', $run('2026-12-26')['read'] === 0);

// Three bad nights
$change = array_fill_keys($of('mega'), 429);
$run('2026-12-27');
$ok('no email after two bad nights', $mails === []);
$mailWorks = false;
$run('2026-12-28');
$ok('an email that could not be sent is tried again', count($mails) === 1 && !Collector::state()['shops']['mega']['mailed']);
$mailWorks = true;
$run('2026-12-29');
$run('2026-12-30');
$ok('then one email, not one each night', count($mails) === 2 && str_contains($mails[1]['message'], 'Mega.pk') && !str_contains($mails[1]['message'], 'PriceOye'), $mails);
$change = [];
$run('2026-12-31');
$ok('a good night ends the count', Collector::state()['shops']['mega']['bad'] === 0 && Collector::state()['shops']['mega']['good'] === '2026-12-31');

// Two runs at once, and a crash
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
WP_Upgrader::create_lock('phone_advisor', 900);
$ok('two runs cannot work together', $run('2027-01-01')['busy'] === true);
update_option('phone_advisor.lock', time() - 1000);
$ok('an old lock from a crash is freed', $run('2027-01-01', 30)['busy'] === false && get_option('phone_advisor.lock') === false);

// More pages than one night allows
$add(array_slice($all, 45));
$fill();
$many = count($of('priceoye'));
$night = function (string $date) use ($run, &$asked, $of): array {
    $asked = [];
    $run($date, 3600);
    return array_values(array_intersect(array_column($asked, 0), $of('priceoye')));
};
$one = $night('2027-01-03');
$two = $night('2027-01-04');
$ok("a shop with $many pages is asked for 60 a night", $many > 60 && count($one) === 60 && count($two) === 60, [count($one), count($two)]);
$ok('the pages left over go first the next night', count(array_unique([...$one, ...$two])) === $many && !array_intersect(array_slice($two, 0, $many - 60), $one));
Collector::switchOn([]);
$ok('everything can be switched off', $run('2027-01-02')['read'] === 0 && wp_next_scheduled(Collector::HOOK) === false);

$failed ? WP_CLI::error("$failed tests failed") : WP_CLI::success('All collector tests passed');
