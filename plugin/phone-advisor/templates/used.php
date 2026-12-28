<?php
/**
 * What to check before buying a used phone.
 *
 * @var string $lang @var bool $inside @var callable $t
 */
defined('ABSPATH') || exit;

require __DIR__ . '/nav.php';
$fixed = [
    '{pta}' => '<a href="https://dirbs.pta.gov.pk/" rel="noopener" target="_blank"><bdi dir="ltr">dirbs.pta.gov.pk</bdi></a>',
    // Without this, Urdu text would show the signs of the dial code in the wrong order.
    '*#06#' => '<bdi dir="ltr">*#06#</bdi>',
];
?>
<h1><?= esc_html($t('used_title')) ?></h1>
<p><?= esc_html($t('used_intro')) ?></p>
<section id="pta">
    <h2><?= esc_html($t('used_pta')) ?></h2>
    <p><?= esc_html($t('used_pta_intro')) ?></p>
    <dl class="pa-types">
        <?php foreach (['ok', 'cpid', 'non', 'lock'] as $type): ?>
        <div class="pa-type-<?= $type ?>">
            <dt><?= esc_html($t("used_type_$type")) ?> <b><?= esc_html($t("used_type_{$type}_do")) ?></b></dt>
            <dd><?= esc_html($t("used_type_{$type}_1")) ?></dd>
            <dd><?= esc_html($t("used_type_{$type}_2")) ?></dd>
        </div>
        <?php endforeach ?>
    </dl>
    <p><?= esc_html($t('used_pta_end')) ?></p>
    <p class="pa-note"><?= esc_html($t('used_pta_sources')) ?> <a href="https://www.pta.gov.pk/assets/media/2025-10-14-FAQs_updated.pdf" rel="noopener" target="_blank"><bdi dir="ltr">pta.gov.pk</bdi></a>, <a href="https://propakistani.pk/2023/12/27/govt-shortlists-hundreds-of-shops-and-smugglers-selling-cpid-and-patched-phones/" rel="nofollow noopener" target="_blank"><bdi dir="ltr">propakistani.pk</bdi></a></p>
</section>
<?php foreach (['before' => 5, 'meet' => 4, 'test' => 8, 'account' => 3, 'pay' => 3] as $step => $count): ?>
<section>
    <h2><?= esc_html($t("used_$step")) ?></h2>
    <ul class="pa-tick">
        <?php for ($i = 1; $i <= $count; $i++): ?><li><label><input type="checkbox"> <span><?= strtr(esc_html($t("used_{$step}_$i")), $fixed) ?></span></label></li><?php endfor ?>
    </ul>
</section>
<?php endforeach ?>
<section class="pa-skip">
    <h2><?= esc_html($t('used_stop')) ?></h2>
    <p><?= esc_html($t('used_stop_text')) ?></p>
</section>
<p class="pa-note"><?= esc_html($t('used_note')) ?></p>
