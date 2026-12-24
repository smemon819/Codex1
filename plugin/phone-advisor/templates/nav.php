<?php
/**
 * Links at the top of every page. The language link keeps the visitor's filters.
 *
 * @var string $page @var string $id @var string $lang @var callable $t
 */
defined('ABSPATH') || exit;

use PhoneAdvisor\Wp\Request;
use PhoneAdvisor\Wp\Router;

$other = $lang === 'ur' ? 'en' : 'ur';
$switch = Request::address(Router::url($page, $other, $id), Request::own());
?>
<nav class="pa-nav">
    <?php foreach (['list' => 'all_phones', 'finder' => 'finder_nav', 'compare' => 'compare_nav', 'used' => 'used_nav'] as $to => $word): ?>
    <a href="<?= esc_url(Router::url($to, $lang)) ?>"<?= $to === $page ? ' aria-current="page"' : '' ?>><?= esc_html($t($word)) ?></a>
    <?php endforeach ?>
    <a href="<?= esc_url($switch) ?>" lang="<?= $other ?>" hreflang="<?= $other ?>-PK"><?= esc_html($t('other_language')) ?></a>
</nav>
