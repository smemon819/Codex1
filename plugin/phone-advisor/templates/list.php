<?php
/**
 * All phones that a shop has in stock.
 *
 * @var array $cards @var string $lang @var callable $t
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Wp\Router;

$other = $lang === 'ur' ? 'en' : 'ur';
?>
<nav class="pa-nav"><a href="<?= esc_url(Router::url('list', $other)) ?>" lang="<?= $other ?>" hreflang="<?= $other ?>-PK"><?= esc_html($t('other_language')) ?></a></nav>
<h1><?= esc_html($t('list_title')) ?></h1>
<p><?= esc_html($cards ? $t('list_intro', ['n' => count($cards)]) : $t('list_empty')) ?></p>
<ul class="pa-list">
    <?php foreach ($cards as $card): $names = $card['labels']['best'] ?: array_filter([$card['labels']['strongest']]); ?>
    <li>
        <h2><a href="<?= esc_url(Router::url('phone', $lang, $card['id'])) ?>"><bdi dir="ltr"><?= esc_html($card['name']) ?></bdi></a></h2>
        <p class="pa-from"><strong><?= esc_html($t('rs', ['n' => number_format($card['price'])])) ?></strong> <bdi dir="ltr"><?= esc_html($card['size']) ?></bdi></p>
        <?php if ($names): ?>
        <p><?= esc_html($t($card['labels']['best'] ? 'best_for' : 'strongest')) ?>: <?= esc_html(implode($lang === 'ur' ? '، ' : ', ', array_map(fn (string $n): string => $t("score_$n"), $names))) ?></p>
        <?php endif ?>
    </li>
    <?php endforeach ?>
</ul>
