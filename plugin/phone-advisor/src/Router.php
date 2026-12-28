<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Public addresses. Urdu is the main language, at the plain address. The English copy of every page is under /en/. */
final class Router
{
    /** Page => address without the language part. */
    public const PAGES = ['list' => 'phones', 'finder' => 'find-a-phone', 'compare' => 'compare-phones', 'used' => 'used-phone-checklist'];

    public static function register(): void
    {
        add_action('init', self::addRules(...));
        add_filter('query_vars', fn (array $vars): array => [...$vars, 'pa_page', 'pa_lang', 'pa_id']);
        add_filter('language_attributes', self::attributes(...));
        add_action('wp_head', self::links(...), 1);
        add_filter('redirect_canonical', fn ($url) => get_query_var('pa_page') ? false : $url);
        add_action('template_redirect', self::show(...));
        add_action('wp_enqueue_scripts', self::styles(...));
        // Late, so an SEO plugin cannot put its own title on our pages.
        add_filter('pre_get_document_title', self::title(...), 99);
        // Yoast SEO would print a second canonical link, title and description.
        add_filter('wpseo_frontend_presenters', fn ($presenters) => get_query_var('pa_page') ? [] : $presenters);
        foreach (['phone_list' => 'list', 'phone_finder' => 'finder'] as $code => $page) {
            add_shortcode($code, fn ($atts): string => self::shortcode($page, (array) $atts));
        }
        add_action('init', fn () => wp_register_sitemap_provider('phones', new Sitemap()));
    }

    public static function addRules(): void
    {
        foreach (['ur' => '', 'en' => 'en/'] as $lang => $prefix) {
            add_rewrite_rule("^{$prefix}phones/([a-z0-9-]+)/?$", "index.php?pa_page=phone&pa_lang=$lang&pa_id=\$matches[1]", 'top');
            foreach (self::PAGES as $page => $slug) {
                add_rewrite_rule("^{$prefix}$slug/?$", "index.php?pa_page=$page&pa_lang=$lang", 'top');
            }
        }
    }

    public static function url(string $page, string $lang, string $id = ''): string
    {
        $path = $page === 'phone' ? "phones/$id" : self::PAGES[$page];
        return home_url(($lang === 'en' ? '/en/' : '/') . "$path/");
    }

    public static function attributes(string $html): string
    {
        return match (get_query_var('pa_page') ? get_query_var('pa_lang') : '') {
            'ur' => 'lang="ur-PK" dir="rtl"',
            'en' => 'lang="en-PK" dir="ltr"',
            default => $html,
        };
    }

    public static function title(string $title): string
    {
        $page = get_query_var('pa_page');
        return $page && !is_404() ? View::title($page, get_query_var('pa_lang'), Store::all()[get_query_var('pa_id')] ?? null) : $title;
    }

    public static function styles(): void
    {
        wp_register_style('phone-advisor', plugins_url('assets/pa.css', PHONE_ADVISOR_DIR . '/phone-advisor.php'), [], PHONE_ADVISOR_VERSION);
        if (get_query_var('pa_page')) {
            wp_enqueue_style('phone-advisor');
        }
    }

    /** For Elementor or any page: [phone_finder] or [phone_list] in Urdu, and [phone_finder lang="en"] in English. The form opens the full page. */
    private static function shortcode(string $page, array $atts): string
    {
        wp_enqueue_style('phone-advisor');
        $lang = ($atts['lang'] ?? '') === 'en' ? 'en' : 'ur';
        return '<div class="pa" lang="' . $lang . '" dir="' . ($lang === 'ur' ? 'rtl' : 'ltr') . '">' . View::render($page, $lang, Store::all(), '', true) . '</div>';
    }

    /**
     * Tells Google which page is for which language. Urdu is the default for everyone else.
     * Each language names itself as canonical: an English page that named the Urdu one would drop out of Google.
     */
    public static function links(): void
    {
        $page = get_query_var('pa_page');
        if (!$page || is_404()) {
            return;
        }
        $id = get_query_var('pa_id');
        printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url(self::url($page, get_query_var('pa_lang'), $id)));
        foreach (['ur-PK' => 'ur', 'en-PK' => 'en', 'x-default' => 'ur'] as $code => $lang) {
            printf("<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\">\n", $code, esc_url(self::url($page, $lang, $id)));
        }
        if (get_query_var('pa_lang') === 'ur') {
            // Asked for early, so Urdu text gets its own font sooner. Browsers need crossorigin here even on the same site.
            printf("<link rel=\"preload\" as=\"font\" type=\"font/woff2\" href=\"%s\" crossorigin>\n", esc_url(plugins_url('assets/fonts/noto-nastaliq-urdu.woff2', PHONE_ADVISOR_DIR . '/phone-advisor.php')));
        }
        // Google should index the plain page, not every mix of filters.
        if (Request::isUsed()) {
            echo "<meta name=\"robots\" content=\"noindex,follow\">\n";
        }
        printf("<meta name=\"description\" content=\"%s\">\n", esc_attr(View::description($page, get_query_var('pa_lang'), Store::all()[$id] ?? null)));
    }

    public static function show(): void
    {
        global $wp_query;
        $page = get_query_var('pa_page');
        if (!$page) {
            return;
        }
        $phones = Store::all();
        if ($page === 'phone' && !isset($phones[get_query_var('pa_id')])) {
            $wp_query->set_404();
            status_header(404);
            return;
        }
        $wp_query->is_home = false;
        status_header(200);
        get_header();
        echo '<main id="content" class="pa" lang="', esc_attr(get_query_var('pa_lang')), '" dir="', get_query_var('pa_lang') === 'ur' ? 'rtl' : 'ltr', '">', View::render($page, get_query_var('pa_lang'), $phones, get_query_var('pa_id')), '</main>';
        get_footer();
        exit;
    }
}
