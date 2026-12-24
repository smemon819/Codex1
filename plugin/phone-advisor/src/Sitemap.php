<?php
declare(strict_types=1);

namespace PhoneAdvisor\Wp;

/** Adds every phone page, in both languages, to the WordPress sitemap. */
final class Sitemap extends \WP_Sitemaps_Provider
{
    public function __construct()
    {
        $this->name = 'phones';
        $this->object_type = 'phones';
    }

    public function get_url_list($page_num, $object_subtype = '')
    {
        if ($page_num !== 1) {
            return [];
        }
        $urls = [];
        foreach (['en', 'ur'] as $lang) {
            foreach (array_keys(Router::PAGES) as $page) {
                $urls[] = ['loc' => Router::url($page, $lang)];
            }
            foreach (array_keys(Store::all()) as $id) {
                $urls[] = ['loc' => Router::url('phone', $lang, $id)];
            }
        }
        return $urls;
    }

    public function get_max_num_pages($object_subtype = '')
    {
        return 1;
    }
}
