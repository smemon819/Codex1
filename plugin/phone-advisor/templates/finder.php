<?php
/**
 * Budget and need in, three groups of phones out.
 *
 * @var array $wants @var array $groups @var ?array{id: string, name: string} $above @var array $brands @var string $lang @var bool $inside @var callable $t
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Offers;
use PhoneAdvisor\Wp\Request;
use PhoneAdvisor\Wp\Router;
use PhoneAdvisor\Wp\View;

$h = $inside ? 'h2' : 'h1';
if (!$inside) {
    require __DIR__ . '/nav.php';
}
$show = function (array $phone) use ($t, $lang, $wants): void {
    // The quick fact that fits the chosen need.
    $fact = ['camera' => 'camera', 'battery' => 'battery_time', 'parents' => 'battery_time', 'gaming' => 'heat', 'long_life' => 'updates'][$wants['need']] ?? 'budget';
    ?>
    <div class="pa-pick">
        <h3><a href="<?= esc_url(Router::url('phone', $lang, $phone['id'])) ?>"><bdi dir="ltr"><?= esc_html($phone['name']) ?></bdi></a></h3>
        <p class="pa-from"><strong><?= esc_html($t('rs', ['n' => number_format($phone['price'])])) ?></strong> <span><?= esc_html($t('at_shop', ['shop' => Offers::SHOPS[$phone['shop']]['name']])) ?></span> <bdi dir="ltr"><?= esc_html($phone['size']) ?></bdi></p>
        <p><b><?= esc_html($t($fact)) ?>:</b> <?= esc_html($phone['text'][$lang][$fact]) ?></p>
        <p><b><?= esc_html($t('buy')) ?></b> <?= esc_html($phone['text'][$lang]['buy']) ?></p>
        <?php if ($wants['used']): ?><p><a href="<?= esc_url(View::usedLinks($phone['name'])['used_olx']) ?>" rel="nofollow noopener" target="_blank"><?= esc_html($t('used_olx')) ?></a></p><?php endif ?>
        <?php if ($phone['issue']): ?><p class="pa-ask"><?= esc_html($t('has_issue')) ?></p><?php endif ?>
        <p class="pa-note"><?= esc_html($t("confidence_{$phone['confidence']}")) ?></p>
    </div>
    <?php
};
?>
<<?= $h ?>><?= esc_html($t('finder_title')) ?></<?= $h ?>>
<form class="pa-form" action="<?= esc_url(Router::url('finder', $lang)) ?>" method="get">
    <div class="pa-fields">
        <label><?= esc_html($t('your_budget')) ?><input type="text" inputmode="numeric" name="budget" value="<?= esc_attr((string) $wants['budget']) ?>" placeholder="80000" required dir="ltr"></label>
        <label><?= esc_html($t('storage')) ?><select name="storage"><option value=""><?= esc_html($t('any')) ?></option>
            <?php foreach (Request::STORAGE as $gb): ?><option value="<?= $gb ?>"<?php selected($wants['storage'], $gb) ?>><?= $gb ?>GB</option><?php endforeach ?></select></label>
        <label><?= esc_html($t('brand')) ?><select name="brand"><option value=""><?= esc_html($t('any')) ?></option>
            <?php foreach ($brands as $brand): ?><option<?php selected($wants['brand'], $brand) ?>><?= esc_html($brand) ?></option><?php endforeach ?></select></label>
    </div>
    <fieldset class="pa-needs"><legend><?= esc_html($t('your_need')) ?></legend>
        <?php foreach (Request::NEEDS as $need): ?><label><input type="radio" name="need" value="<?= $need ?>" required<?php checked($wants['need'], $need) ?>> <?= esc_html($t("need_$need")) ?></label><?php endforeach ?>
    </fieldset>
    <p><label class="pa-check"><input type="checkbox" name="5g" value="1"<?php checked($wants['5g']) ?>> <?= esc_html($t('need_5g')) ?></label>
        <label class="pa-check"><input type="checkbox" name="used" value="1"<?php checked($wants['used']) ?>> <?= esc_html($t('need_used')) ?></label></p>
    <p><button><?= esc_html($t('find')) ?></button></p>
</form>
<?php if ($wants['asked'] && !$groups): ?><p class="pa-none" role="status"><?= esc_html($t('finder_missing')) ?></p><?php endif ?>

<?php if ($groups && $wants['used']): ?><p class="pa-none"><?= esc_html($t('used_finder')) ?> <a href="<?= esc_url(Router::url('used', $lang)) ?>"><?= esc_html($t('used_check')) ?></a></p><?php endif ?>

<?php foreach ($groups as $group => $picks): if ($group !== 'best' && !$groups['best']) { continue; } ?>
<section class="pa-group">
    <h2><?= esc_html($t("group_$group")) ?></h2>
    <?php if (!$picks && $group === 'longest' && $above): ?><p class="pa-none"><?= esc_html($t('longest_above')) ?> <a href="<?= esc_url(Router::url('phone', $lang, $above['id'])) ?>"><bdi dir="ltr"><?= esc_html($above['name']) ?></bdi></a></p>
    <?php elseif (!$picks): ?><p class="pa-none"><?= esc_html($t("group_{$group}_none")) ?></p><?php else: $show($picks[0]) ?>
        <?php if (count($picks) > 1): ?>
        <details><summary><?= esc_html($t('more_choices', ['n' => count($picks) - 1])) ?></summary><?php array_map($show, array_slice($picks, 1)) ?></details>
        <?php endif ?>
    <?php endif ?>
</section>
<?php endforeach;
$top = array_column(array_filter(array_map(fn (array $picks) => $picks[0] ?? null, $groups)), 'id');
if (count($top) > 1): ?>
<p class="pa-more"><a href="<?= esc_url(add_query_arg(array_combine(array_slice(['a', 'b', 'c'], 0, count($top)), $top), Router::url('compare', $lang))) ?>" rel="nofollow"><?= esc_html($t('compare_these')) ?></a></p>
<?php endif ?>
<?php if ($groups): ?><p class="pa-note"><?= esc_html($t('price_note')) ?></p><?php endif ?>
