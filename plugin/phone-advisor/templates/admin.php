<?php
/**
 * The owner's screens.
 *
 * @var string $screen @var array<string, string> $screens @var array{bool, string}|false $message @var array<string, array> $live
 * @var list<object> $changes on Waiting and History @var int $total on Waiting @var ?array $phone on Prices
 * @var ?int $newer @var ?int $older on History: how many changes the next page skips
 * @var array $state @var list<string> $on on Collector
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Offers;
use PhoneAdvisor\Phone;
use PhoneAdvisor\ShopPage;
use PhoneAdvisor\Wp\Admin;
use PhoneAdvisor\Wp\Router;

$button = function (string $do, int $id, string $word, bool $main = false): void {
    ?>
    <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
        <?php wp_nonce_field('phone_advisor') ?>
        <input type="hidden" name="action" value="phone_advisor"><input type="hidden" name="do" value="<?= esc_attr($do) ?>"><input type="hidden" name="id" value="<?= $id ?>">
        <button class="button<?= $main ? ' button-primary' : '' ?>"><?= esc_html($word) ?></button>
    </form>
    <?php
};
$value = fn (?string $text): string => $text === null ? '<i>nothing</i>' : '<span dir="auto">' . nl2br(esc_html($text)) . '</span>';
$table = function (object $change) use ($value): void {
    $rows = Admin::diff($change->old_data, $change->new_data);
    ?>
    <details<?= count($rows) <= 12 ? ' open' : '' ?>><summary><?= count($rows) ?> differences</summary>
    <table class="widefat striped"><thead><tr><th>What</th><th>Old</th><th>New</th><th>Source</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?>
        <tr><td><?= esc_html($row['what']) ?></td><td><?= $value($row['old']) ?></td><td><b><?= $value($row['new']) ?></b></td><td><?php if ($row['source']): ?><a href="<?= esc_url($row['source'], ['https']) ?>" target="_blank" rel="noopener noreferrer"><?= esc_html((string) parse_url($row['source'], PHP_URL_HOST)) ?></a><?php endif ?></td></tr>
        <?php endforeach ?>
    </tbody></table></details>
    <?php
};
$name = fn (object $change): string => json_decode($change->new_data, true)['name'];
?>
<style>
.pa-admin .pa-box{background:#fff;border:1px solid #c3c4c7;padding:12px 16px;margin:16px 0;max-width:1100px}
.pa-admin .pa-box h2{margin:0 0 6px}
.pa-admin .pa-buttons{display:flex;gap:8px;margin-top:12px}
.pa-admin .pa-ticks label{display:block;padding:8px 0}
.pa-admin summary{cursor:pointer;padding:6px 0}
.pa-admin td{overflow-wrap:anywhere}
.pa-admin .pa-offer{display:grid;grid-template-columns:150px 110px 130px 130px minmax(180px,1fr) auto;gap:8px;align-items:end;padding:10px 0;border-top:1px solid #dcdcde}
.pa-admin .pa-offer :is(input,select){width:100%;max-width:none;min-height:40px}
@media(max-width:900px){.pa-admin .pa-offer{grid-template-columns:1fr 1fr}}
</style>
<div class="wrap pa-admin">
    <h1>Phone Advisor</h1>
    <?php if ($message): ?><div class="notice notice-<?= $message[0] ? 'success' : 'error' ?>"><p><?= esc_html($message[1]) ?></p></div><?php endif ?>
    <nav class="nav-tab-wrapper">
        <?php foreach ($screens as $key => $word): ?><a class="nav-tab<?= $key === $screen ? ' nav-tab-active' : '' ?>" href="<?= esc_url(Admin::url($key)) ?>"><?= esc_html($word) ?></a><?php endforeach ?>
    </nav>

<?php if ($screen === 'waiting'): ?>
    <p><?= $total ? esc_html("$total waiting for your decision." . ($total > count($changes) ? ' Showing the newest ' . count($changes) . '.' : '')) : 'Nothing is waiting. Small, safe changes publish themselves.' ?></p>
    <?php foreach ($changes as $change): $fits = PhoneAdvisor\Wp\Store::fits($change); ?>
    <div class="pa-box" data-phone="<?= esc_attr($change->phone_id) ?>">
        <h2><?= esc_html($name($change)) ?></h2>
        <p><b>Why it waits:</b> <?= esc_html(str_replace("\n", '; ', $change->reasons)) ?>. <span class="description">Proposed <?= esc_html($change->created) ?> UTC</span></p>
        <?php $table($change) ?>
        <?php if (!$fits): ?><p><b>The same part of the live phone changed after this was proposed, so it cannot be approved.</b> Refuse it and check the phone again.</p><?php endif ?>
        <div class="pa-buttons"><?php $fits && $button('approve', (int) $change->id, 'Approve', true); $button('refuse', (int) $change->id, 'Refuse') ?></div>
    </div>
    <?php endforeach ?>

<?php elseif ($screen === 'history'): ?>
    <p>Published changes, newest first. Undo works while nothing newer has changed the same price or the same text.</p>
    <?php foreach ($changes as $change): ?>
    <div class="pa-box" data-phone="<?= esc_attr($change->phone_id) ?>">
        <h2><?= esc_html($name($change)) ?></h2>
        <p class="description"><?= $change->old_data === null ? 'New phone. ' : '' ?>Published <?= esc_html($change->decided) ?> UTC<?= $change->reasons === '' ? ' by the checker' : ' after approval' ?></p>
        <?php $table($change) ?>
        <?php if (PhoneAdvisor\Wp\Store::fits($change)): ?><div class="pa-buttons"><?php $button('undo', (int) $change->id, $change->old_data === null ? 'Undo and remove this phone' : 'Undo') ?></div><?php endif ?>
    </div>
    <?php endforeach ?>
    <p>
        <?php if ($newer !== null): ?><a class="button" href="<?= esc_url(Admin::url('history', ['older' => (string) $newer])) ?>">Newer changes</a><?php endif ?>
        <?php if ($older !== null): ?><a class="button" href="<?= esc_url(Admin::url('history', ['older' => (string) $older])) ?>">Older changes</a><?php endif ?>
    </p>

<?php elseif ($screen === 'collector'): ?>
    <p>Every night this reads price and stock from the shops you switch on. It uses no AI. Safe changes go live, and odd prices wait on the Waiting screen.</p>
    <?php if ($on && $state['ran'] < time() - 36 * HOUR_IN_SECONDS): ?><p><b><?= $state['ran'] ? 'The job has not run for more than 36 hours. Check the timer of your hosting.' : 'The job has not run yet.' ?></b></p><?php endif ?>
    <form class="pa-box pa-ticks" method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
        <?php wp_nonce_field('phone_advisor', '_wpnonce', false) ?>
        <input type="hidden" name="action" value="phone_advisor"><input type="hidden" name="do" value="shops">
        <h2>Shops to read</h2>
        <?php foreach (ShopPage::SHOPS as $shop): ?><label><input type="checkbox" name="shop_<?= esc_attr($shop) ?>" value="1"<?php checked(in_array($shop, $on, true)) ?>> <?= esc_html(Offers::SHOPS[$shop]['name']) ?></label><?php endforeach ?>
        <p class="description">Switch a shop off if it asks you to stop. Its prices leave the site <?= Offers::FRESH_DAYS ?> days after the last check.</p>
        <button class="button button-primary">Save</button>
    </form>
    <h2>Last night<?= $state['night'] ? ': ' . esc_html($state['night']) : '' ?></h2>
    <table class="widefat striped" style="max-width:1100px"><thead><tr><th>Shop</th><th>Pages read</th><th>Failed</th><th>Last good night</th><th>Problems</th></tr></thead><tbody>
        <?php foreach (array_intersect_key($state['shops'], array_flip(ShopPage::SHOPS)) as $shop => $of): ?>
        <tr data-shop="<?= esc_attr($shop) ?>"><td><b><?= esc_html(Offers::SHOPS[$shop]['name']) ?></b></td><td><?= (int) $of['read'] ?></td><td><?= (int) $of['failed'] ?></td><td><?= esc_html($of['good'] ?: 'none yet') ?></td><td><?php if ($of['stopped']): ?><b>Stopped: <?= esc_html($of['stopped']) ?></b><?php endif ?>
            <?php if ($of['problems']): ?><details><summary>Pages with a problem: <?= count($of['problems']) ?></summary><?php foreach ($of['problems'] as [$url, $why]): ?><p><a href="<?= esc_url($url, ['https']) ?>" target="_blank" rel="noopener noreferrer"><?= esc_html($url) ?></a><br><?= esc_html($why) ?></p><?php endforeach ?></details><?php endif ?></td></tr>
        <?php endforeach ?>
    </tbody></table>
    <p><?php $button('run', 0, 'Read pages now (20 seconds)') ?></p>

<?php else: ?>
    <p>Open the shop page, then type what you see there. Saving records today as the date you checked. A price is hidden after <?= Offers::FRESH_DAYS ?> days.</p>
    <form method="get" action="<?= esc_url(admin_url('admin.php')) ?>">
        <input type="hidden" name="page" value="phone-advisor"><input type="hidden" name="screen" value="prices">
        <label>Phone <select name="phone"><option value="">Choose a phone</option>
            <?php foreach ($live as $id => $row): ?><option value="<?= esc_attr($id) ?>"<?php selected($phone['id'] ?? '', $id) ?>><?= esc_html($row['name']) ?></option><?php endforeach ?></select></label>
        <button class="button">Open</button>
    </form>
    <?php if ($phone): ?>
    <p><a href="<?= esc_url(Router::url('phone', 'en', $phone['id'])) ?>">See the page</a></p>
    <?php foreach ($phone['variants'] as $size): $has = array_column($size['offers'] ?? [], null, 'shop'); ?>
    <div class="pa-box" data-size="<?= esc_attr($size['variant']) ?>">
        <h2><?= esc_html("{$phone['name']}, {$size['variant']}") ?></h2>
        <?php foreach ([...array_values($has), null] as $offer): $free = array_diff_key(Offers::SHOPS, $has); if (!$offer && !$free) { continue; } ?>
        <form class="pa-offer" method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
            <?php wp_nonce_field('phone_advisor', '_wpnonce', false) ?>
            <input type="hidden" name="action" value="phone_advisor"><input type="hidden" name="do" value="offer"><input type="hidden" name="phone" value="<?= esc_attr($phone['id']) ?>"><input type="hidden" name="size" value="<?= esc_attr($size['variant']) ?>">
            <?php if ($offer): ?><div><input type="hidden" name="shop" value="<?= esc_attr($offer['shop']) ?>"><b><?= esc_html(Offers::SHOPS[$offer['shop']]['name'] ?? $offer['shop']) ?></b><br><span class="description">Checked <?= esc_html($offer['checked']) ?></span></div>
            <?php else: ?><label>Add a shop<select name="shop"><?php foreach ($free as $key => $shop): ?><option value="<?= esc_attr($key) ?>"><?= esc_html($shop['name']) ?></option><?php endforeach ?></select></label><?php endif ?>
            <label>Price (Rs)<input name="price" inputmode="numeric" required value="<?= esc_attr((string) ($offer['price'] ?? '')) ?>"></label>
            <label>Stock<select name="stock"><?php foreach (Phone::STOCK as $stock): ?><option value="<?= esc_attr($stock) ?>"<?php selected($offer['stock'] ?? '', $stock) ?>><?= esc_html(str_replace('_', ' ', $stock)) ?></option><?php endforeach ?></select></label>
            <label>PTA approved<select name="pta"><?php $pta = $offer ? ['yes' => true, 'no' => false, '' => null] : []; foreach (['' => 'not stated', 'yes' => 'yes', 'no' => 'no'] as $key => $word): ?><option value="<?= $key ?>"<?php selected($offer && $pta[$key] === $offer['pta']) ?>><?= $word ?></option><?php endforeach ?></select></label>
            <label><?php if ($offer): ?><a href="<?= esc_url($offer['url'], ['https']) ?>" target="_blank" rel="noopener noreferrer">Open link</a><?php else: ?>Link<?php endif ?><input name="url" type="url" required value="<?= esc_attr($offer['url'] ?? '') ?>"></label>
            <button class="button"><?= $offer ? 'Save, checked today' : 'Add' ?></button>
        </form>
        <?php endforeach ?>
    </div>
    <?php endforeach ?>
    <?php endif ?>
<?php endif ?>
</div>
