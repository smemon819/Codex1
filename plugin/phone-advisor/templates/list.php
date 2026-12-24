<?php
/**
 * Phones that a shop has in stock, with search and filters. Works without JavaScript.
 *
 * @var array $cards @var int $unknown @var array $wants @var string $sort @var array $loosen @var int $active @var array $brands @var bool $any
 * @var string $lang @var bool $inside @var callable $t
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Filter;
use PhoneAdvisor\Labels;
use PhoneAdvisor\Scorer;
use PhoneAdvisor\Wp\Request;
use PhoneAdvisor\Wp\Router;

$h = $inside ? 'h2' : 'h1';
$url = Router::url('list', $lang);
$link = fn (array $change): string => Request::address($url, array_filter($change + $wants, fn (mixed $v) => $v !== null && $v !== '' && $v !== []));
$sorts = ['price' => $t('sort_price')];
foreach (Scorer::NAMES as $name) {
    $sorts[$name] = $t("score_$name");
}
if (!$inside) {
    require __DIR__ . '/nav.php';
}
?>
<<?= $h ?>><?= esc_html($t('list_title')) ?></<?= $h ?>>
<form class="pa-form" action="<?= esc_url($url) ?>" method="get" role="search">
    <div class="pa-search">
        <label for="pa-q"><?= esc_html($t('q')) ?></label>
        <input id="pa-q" type="search" name="q" value="<?= esc_attr($wants['q']) ?>" maxlength="80" aria-describedby="pa-hint" dir="auto">
        <button><?= esc_html($t('apply')) ?></button>
        <small id="pa-hint"><?= esc_html($t('q_hint')) ?></small>
    </div>
    <ul class="pa-ranges">
        <?php foreach (Request::RANGES as [$min, $max]): $on = $wants['min'] === $min && $wants['max'] === $max; ?>
        <li><a href="<?= esc_url($link($on ? ['min' => null, 'max' => null] : ['min' => $min, 'max' => $max])) ?>" rel="nofollow"<?= $on ? ' aria-current="true"' : '' ?>><?= esc_html($t($min === null ? 'range_under' : ($max === null ? 'range_over' : 'range_between'), ['a' => number_format((int) $min), 'b' => number_format((int) $max)])) ?></a></li>
        <?php endforeach ?>
    </ul>
    <details<?= $active && !$cards ? ' open' : '' ?>>
        <summary><?= esc_html($active ? $t('filters_on', ['n' => $active]) : $t('filters')) ?></summary>
        <div class="pa-fields">
            <label><?= esc_html($t('min')) ?><input type="text" inputmode="numeric" name="min" value="<?= esc_attr((string) $wants['min']) ?>" dir="ltr"></label>
            <label><?= esc_html($t('max')) ?><input type="text" inputmode="numeric" name="max" value="<?= esc_attr((string) $wants['max']) ?>" dir="ltr"></label>
            <?php foreach (['ram' => Request::RAM, 'storage' => Request::STORAGE] as $name => $options): ?>
            <label><?= esc_html($t($name)) ?><select name="<?= $name ?>"><option value=""><?= esc_html($t('any')) ?></option>
                <?php foreach ($options as $gb): ?><option value="<?= $gb ?>"<?php selected($wants[$name], $gb) ?>><?= $gb ?>GB</option><?php endforeach ?></select></label>
            <?php endforeach ?>
            <label><?= esc_html($t('sort')) ?><select name="sort">
                <?php foreach ($sorts as $name => $word): ?><option value="<?= esc_attr($name === 'price' && $wants['sort'] === '' ? '' : $name) ?>"<?php selected($sort, $name) ?>><?= esc_html($word) ?></option><?php endforeach ?></select></label>
        </div>
        <fieldset><legend><?= esc_html($t('brand')) ?></legend>
            <?php foreach ($brands as $brand): ?><label><input type="checkbox" name="brand[]" value="<?= esc_attr($brand) ?>"<?php checked(in_array($brand, $wants['brand'], true)) ?>> <bdi dir="ltr"><?= esc_html($brand) ?></bdi></label><?php endforeach ?>
        </fieldset>
        <fieldset><legend><?= esc_html($t('f')) ?></legend>
            <?php foreach (array_keys(Filter::FEATURES) as $feature): ?><label><input type="checkbox" name="f[]" value="<?= esc_attr($feature) ?>"<?php checked(in_array($feature, $wants['f'], true)) ?>> <?= esc_html($t("f_$feature")) ?></label><?php endforeach ?>
        </fieldset>
        <p><button><?= esc_html($t('apply')) ?></button> <a href="<?= esc_url($url) ?>"><?= esc_html($t('clear')) ?></a></p>
    </details>
</form>

<div class="pa-count" role="status">
    <p><strong><?= esc_html($any ? ($cards ? $t(count($cards) === 1 ? 'list_found_one' : 'list_found', ['n' => count($cards)]) : $t('list_none')) : $t('list_empty')) ?></strong></p>
    <?php if ($unknown): ?><p class="pa-note"><?= esc_html($t($unknown === 1 ? 'left_out_one' : 'left_out', ['n' => $unknown])) ?></p><?php endif ?>
    <?php if ($loosen): ?>
    <p><?= esc_html($t('loosen')) ?></p>
    <ul class="pa-ranges"><?php foreach ($loosen as $name => $count): ?><li><a href="<?= esc_url($link([$name => null])) ?>" rel="nofollow"><?= esc_html($t('loosen_item', ['filter' => $t($name), 'n' => $count])) ?></a></li><?php endforeach ?></ul>
    <?php endif ?>
</div>
<ul class="pa-list">
    <?php foreach ($cards as $card): $names = $card['labels']['best'] ?: array_filter([$card['labels']['strongest']]); ?>
    <li>
        <h2><a href="<?= esc_url(Router::url('phone', $lang, $card['id'])) ?>"><bdi dir="ltr"><?= esc_html($card['name']) ?></bdi></a></h2>
        <p class="pa-from"><strong><?= esc_html($t('rs', ['n' => number_format($card['price'])])) ?></strong> <bdi dir="ltr"><?= esc_html($card['size']) ?></bdi></p>
        <?php if ($sort !== 'price'): ?><p><?= esc_html($t("score_$sort")) ?>: <b><?= esc_html(Labels::basis($card['main'], $sort) === 'none' ? $t('no_facts') : number_format($card['scores'][$sort], 1)) ?></b></p><?php endif ?>
        <?php if ($names): ?>
        <p><?= esc_html($t($card['labels']['best'] ? 'best_for' : 'strongest')) ?>: <?= esc_html(implode($lang === 'ur' ? '، ' : ', ', array_map(fn (string $n): string => $t("score_$n"), $names))) ?></p>
        <?php endif ?>
    </li>
    <?php endforeach ?>
</ul>
