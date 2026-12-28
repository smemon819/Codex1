<?php
/**
 * One phone. Variables come from View::phone().
 *
 * @var array $row @var array $text @var array $blocks @var array $gone @var ?array $deal @var array $scores @var array $labels
 * @var string $five @var ?string $schema @var string $lang @var callable $t @var PhoneAdvisor\Phone $main @var callable $known @var callable $accessories
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Labels;
use PhoneAdvisor\Offers;
use PhoneAdvisor\Scorer;
use PhoneAdvisor\Wp\Router;
use PhoneAdvisor\Wp\View;
use PhoneAdvisor\Wp\Words;

$list = function (array $items): void {
    echo '<ul>';
    foreach ($items as $item) {
        echo '<li>', esc_html($item), '</li>';
    }
    echo '</ul>';
};
$facts = [
    'budget' => esc_html($text['budget']), 'camera' => esc_html($text['camera']), 'battery_time' => esc_html($text['battery_time']), 'heat' => esc_html($text['heat']),
    'five' => esc_html($t($five)), 'glass' => View::ltr($text['glass']), 'ip' => View::ltr($text['ip']), 'screen' => View::ltr($text['screen']),
    'battery' => View::ltr($text['battery']), 'updates' => View::ltr($text['updates']), 'memory_card' => esc_html($t($known($main, 'memory_card'))), 'nfc' => esc_html($t($known($main, 'nfc'))),
    'accessories' => $accessories($main),
];
?>
<?php require __DIR__ . '/nav.php' ?>

<h1><bdi dir="ltr"><?= esc_html($row['name']) ?></bdi></h1>
<?php if ($labels['best'] || $labels['strongest'] || $labels['weak']): ?>
<dl class="pa-labels">
    <?php if ($labels['best'] || $labels['strongest']): ?>
    <div><dt><?= esc_html($t($labels['best'] ? 'best_for' : 'strongest')) ?></dt>
        <?php foreach ($labels['best'] ?: [$labels['strongest']] as $name): ?><dd><?= esc_html($t("score_$name")) ?></dd><?php endforeach ?></div>
    <?php endif ?>
    <?php if ($labels['weak']): ?>
    <div class="pa-weak"><dt><?= esc_html($t('weak')) ?></dt><dd><?= esc_html($t("score_{$labels['weak']}")) ?></dd></div>
    <?php endif ?>
</dl>
<?php endif ?>

<p><a href="<?= esc_url(add_query_arg('a', $row['id'], Router::url('compare', $lang))) ?>" rel="nofollow"><?= esc_html($t('compare_this')) ?></a></p>

<section class="pa-prices">
    <h2><?= esc_html($t('prices')) ?></h2>
    <?php if (!$blocks): ?><p class="pa-none"><?= esc_html($t('not_available')) ?></p><?php endif ?>
    <?php foreach ($blocks as $block): ?>
    <div class="pa-size">
        <h3><bdi dir="ltr"><?= esc_html($block['size']) ?></bdi></h3>
        <ul>
            <?php foreach ($block['offers'] as $offer): $low = $offer === $block['best']; ?>
            <li<?= $low ? ' class="pa-low"' : '' ?>>
                <a href="<?= esc_url($offer['url']) ?>" target="_blank" rel="nofollow noopener"><bdi dir="ltr"><?= esc_html(Offers::SHOPS[$offer['shop']]['name']) ?></bdi></a>
                <strong><?= esc_html($t('rs', ['n' => number_format($offer['price'])])) ?></strong>
                <small>
                    <?php if ($low): ?><b><?= esc_html($t($block['word'])) ?></b><?php endif ?>
                    <?php if ($low && $block['save'] !== null): ?><span><?= esc_html($block['save'] ? $t('save', ['n' => number_format($block['save'])]) : $t('same_price')) ?></span><?php endif ?>
                    <?php if ($offer['pta'] === null): ?><span class="pa-ask"><?= esc_html($t('pta_unstated')) ?></span><?php endif ?>
                    <?php if (count($block['offers']) === 1): ?><span><?= esc_html($t('one_shop')) ?></span><?php endif ?>
                    <span><?= esc_html($t('checked', ['date' => Words::date($offer['checked'], $lang)])) ?></span>
                </small>
            </li>
            <?php endforeach ?>
        </ul>
    </div>
    <?php endforeach ?>
    <?php if ($deal): $bdi = fn (string $size): string => '<bdi dir="ltr">' . esc_html($size) . '</bdi>'; ?>
    <p class="pa-deal"><?= $t('better_deal', ['big' => $bdi($deal['big']), 'small' => $bdi($deal['small']), 'n' => $deal['n']]) // Fixed words and escaped sizes only. ?></p>
    <?php endif ?>
    <?php if ($blocks && $gone): ?><p><?= esc_html($t('sizes_gone')) ?>: <bdi dir="ltr"><?= esc_html(implode(', ', $gone)) ?></bdi></p><?php endif ?>
    <?php if ($blocks): ?><p class="pa-note"><?= esc_html($t('price_note')) ?></p><?php endif ?>
</section>

<section>
    <h2><?= esc_html($t('facts')) ?></h2>
    <table class="pa-facts">
        <?php foreach ($facts as $key => $html): ?>
        <tr><th scope="row"><?= esc_html($t($key)) ?></th><td><?= $html // Escaped above. ?></td></tr>
        <?php endforeach ?>
    </table>
    <p class="pa-note"><?= esc_html($t('covers_note')) ?></p>
</section>

<section>
    <h2><?= esc_html($t('scores')) ?></h2>
    <ul class="pa-scores">
        <?php foreach (Scorer::NAMES as $name): ?>
        <?php $none = Labels::basis($main, $name) === 'none' ?><li<?= $none ? ' class="pa-empty"' : '' ?>><span><?= esc_html($t("score_$name")) ?></span><i style="--v:<?= esc_attr($none ? '0' : (string) $scores[$name]) ?>"></i><b><?= esc_html($none ? $t('no_facts') : number_format($scores[$name], 1)) ?></b></li>
        <?php endforeach ?>
    </ul>
    <p class="pa-note"><?= esc_html($t("confidence_{$scores['confidence']}")) ?> <?= esc_html($t('scores_note')) ?></p>
</section>

<div class="pa-two">
    <section><h2><?= esc_html($t('pros')) ?></h2><?php $list($text['pros']) ?></section>
    <section><h2><?= esc_html($t('cons')) ?></h2><?php $list($text['cons']) ?></section>
</div>
<section><h2><?= esc_html($t('issues')) ?></h2><p><?= esc_html($text['issues']) ?></p></section>
<section><h2><?= esc_html($t('reports')) ?></h2><?php $list($text['reports']) ?></section>
<div class="pa-two">
    <section class="pa-buy"><h2><?= esc_html($t('buy')) ?></h2><p><?= esc_html($text['buy']) ?></p></section>
    <section class="pa-skip"><h2><?= esc_html($t('avoid')) ?></h2><p><?= esc_html($text['avoid']) ?></p></section>
</div>
<section class="pa-used">
    <h2><?= esc_html($t('used_box')) ?></h2>
    <p><?php if ($prices = array_filter(array_column($blocks, 'price'))): ?><?= esc_html($t('used_box_new', ['price' => $t('rs', ['n' => number_format(min($prices))])])) ?> <?php endif ?><?= esc_html($t('used_box_text')) ?></p>
    <p><?= esc_html($t('used_box_pta')) ?> <a href="<?= esc_url(Router::url('used', $lang)) ?>#pta"><?= esc_html($t('used_pta')) ?></a></p>
    <p><a href="<?= esc_url(Router::url('used', $lang)) ?>"><?= esc_html($t('used_check')) ?></a></p>
    <ul class="pa-ranges">
        <?php foreach (View::usedLinks($row['name']) as $word => $url): ?><li><a href="<?= esc_url($url) ?>" rel="nofollow noopener" target="_blank"><?= esc_html($t($word)) ?></a></li><?php endforeach ?>
    </ul>
</section>
<section>
    <h2><?= esc_html($t('sources')) ?></h2>
    <ul class="pa-sources">
        <?php foreach ($row['sources'] as $url): ?>
        <li><a href="<?= esc_url($url) ?>" rel="nofollow noopener" target="_blank"><bdi dir="ltr"><?= esc_html(preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST))) ?></bdi></a></li>
        <?php endforeach ?>
    </ul>
</section>
<?php if ($schema): ?><script type="application/ld+json"><?= $schema // JSON with < and > encoded. ?></script><?php endif ?>
