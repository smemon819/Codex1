<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Public addresses. Every page exists once in English and once in Urdu, under /ur/. */
final class Router
{
    /** Page => address without the language part. */
    public const PAGES = ['list' => 'phones'];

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
        add_action('init', fn () => wp_register_sitemap_provider('phones', new Sitemap()));
    }

    public static function addRules(): void
    {
        foreach (['en' => '', 'ur' => 'ur/'] as $lang => $prefix) {
            add_rewrite_rule("^{$prefix}phones/([a-z0-9-]+)/?$", "index.php?pa_page=phone&pa_lang=$lang&pa_id=\$matches[1]", 'top');
            foreach (self::PAGES as $page => $slug) {
                add_rewrite_rule("^{$prefix}$slug/?$", "index.php?pa_page=$page&pa_lang=$lang", 'top');
            }
        }
    }

    public static function url(string $page, string $lang, string $id = ''): string
    {
        $path = $page === 'phone' ? "phones/$id" : self::PAGES[$page];
        return home_url(($lang === 'ur' ? '/ur/' : '/') . "$path/");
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
        if (get_query_var('pa_page')) {
            wp_enqueue_style('phone-advisor', plugins_url('assets/pa.css', PHONE_ADVISOR_DIR . '/phone-advisor.php'), [], PHONE_ADVISOR_VERSION);
        }
    }

    /** Tells Google which page is for which language. */
    public static function links(): void
    {
        $page = get_query_var('pa_page');
        if (!$page || is_404()) {
            return;
        }
        $id = get_query_var('pa_id');
        printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url(self::url($page, get_query_var('pa_lang'), $id)));
        foreach (['en-PK' => 'en', 'ur-PK' => 'ur', 'x-default' => 'en'] as $code => $lang) {
            printf("<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\">\n", $code, esc_url(self::url($page, $lang, $id)));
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
        echo '<main id="content" class="pa">', View::render($page, get_query_var('pa_lang'), $phones, get_query_var('pa_id')), '</main>';
        get_footer();
        exit;
    }
}
