<?php

namespace ArtPress\Tests\Unit;

use ArtPress\Tests\TestCase;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

/**
 * Read-only REST data behind the WebMCP browser tools (inc/webmcp.php).
 */
class WebMcpTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_title')->alias(static function ($v) {
            return strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $v), '-'));
        });
        Functions\when('wp_strip_all_tags')->alias('strip_tags');
        Functions\when('strip_shortcodes')->alias(static function ($c) {
            return preg_replace('/\[[^\]]+\]/', '', $c);
        });

        $this->requireTheme('inc/setup.php');
        $this->requireTheme('inc/template-helpers.php');
        $this->requireTheme('inc/webmcp.php');
    }

    private function post(array $props = []): \WP_Post {
        return new \WP_Post($props + [
            'ID'            => 7,
            'post_type'     => 'post',
            'post_status'   => 'publish',
            'post_password' => '',
            'post_author'   => 3,
            'post_content'  => '<p>Hello world</p>',
        ]);
    }

    /** Stubs the template functions used to build an article. */
    private function stubArticleFunctions(int $published = 1000, int $modified = 1000): void {
        Functions\when('get_the_title')->justReturn('Rock &amp; Roll');
        Functions\when('get_permalink')->justReturn('https://example.com/rock/');
        Functions\when('get_the_excerpt')->justReturn('<b>Short</b> &hellip;');
        Functions\when('get_post_field')->justReturn('one two three');
        Functions\when('get_the_terms')->alias(static function ($post, $taxonomy) {
            return 'category' === $taxonomy
                ? [new \WP_Term(['name' => 'Music &amp; Arts'])]
                : false;
        });
        Functions\when('get_post_time')->alias(static function ($format) use ($published) {
            return 'U' === $format ? $published : '2026-01-01T00:00:00+00:00';
        });
        Functions\when('get_post_modified_time')->alias(static function ($format) use ($modified) {
            return 'U' === $format ? $modified : '2026-01-05T00:00:00+00:00';
        });
        Functions\when('get_the_author_meta')->justReturn('Jane Doe');
    }

    // ----- Setting -----

    public function test_disabled_by_default() {
        Functions\when('get_option')->justReturn([]);
        $this->assertFalse(artpress_webmcp_enabled());
    }

    public function test_enabled_by_setting_and_filterable() {
        Functions\when('get_option')->justReturn(['webmcp' => true]);
        $this->assertTrue(artpress_webmcp_enabled());

        Filters\expectApplied('artpress_webmcp_enabled')->andReturn(false);
        $this->assertFalse(artpress_webmcp_enabled());
    }

    // ----- Query args -----

    public function test_query_args_defaults_to_published_public_posts() {
        $this->assertSame([
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'has_password'        => false,
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'posts_per_page'      => 10,
        ], artpress_webmcp_query_args([]));
    }

    public function test_query_args_maps_filters() {
        $args = artpress_webmcp_query_args([
            'search'   => '  election  ',
            'category' => 'World News',
            'tag'      => 'eu',
            'after'    => '2026-01-01',
            'before'   => '2026-02-01',
            'limit'    => 5,
        ]);

        $this->assertSame('election', $args['s']);
        $this->assertSame('world-news', $args['category_name']);
        $this->assertSame('eu', $args['tag']);
        $this->assertSame([['after' => '2026-01-01', 'before' => '2026-02-01', 'inclusive' => true]], $args['date_query']);
        $this->assertSame(5, $args['posts_per_page']);
    }

    public function test_query_args_drops_invalid_dates() {
        $args = artpress_webmcp_query_args(['after' => 'yesterday', 'before' => '2026-1-1']);
        $this->assertArrayNotHasKey('date_query', $args);
    }

    /**
     * @dataProvider limitProvider
     */
    public function test_limit_is_clamped($input, $expected) {
        $this->assertSame($expected, artpress_webmcp_limit($input));
    }

    public function limitProvider() {
        return [
            'missing'   => [null, 10],
            'empty'     => ['', 10],
            'zero'      => [0, 1],
            'negative'  => [-4, 1],
            'normal'    => ['7', 7],
            'too large' => [500, 20],
        ];
    }

    // ----- Plain text -----

    public function test_plain_text_keeps_paragraphs_and_drops_markup() {
        $html = "<!-- wp:paragraph --><p>First &amp; <a href=\"#\">linked</a>.</p><!-- /wp:paragraph -->"
            . "<h2>Heading</h2>[gallery ids=\"1\"]<ul><li>One</li><li>Two</li></ul><p>Line<br>break&nbsp;here</p>";

        $this->assertSame(
            "First & linked.\n\nHeading\n\nOne\n\nTwo\n\nLine\nbreak here",
            artpress_webmcp_plain_text($html)
        );
    }

    // ----- Visibility -----

    public function test_only_published_posts_without_password_are_public() {
        $this->assertTrue(artpress_webmcp_is_public_post($this->post()));
        $this->assertFalse(artpress_webmcp_is_public_post($this->post(['post_status' => 'draft'])));
        $this->assertFalse(artpress_webmcp_is_public_post($this->post(['post_password' => 'secret'])));
        $this->assertFalse(artpress_webmcp_is_public_post($this->post(['post_type' => 'page'])));
        $this->assertFalse(artpress_webmcp_is_public_post(null));
    }

    public function test_resolve_post_by_url() {
        Functions\expect('url_to_postid')->once()->with('https://example.com/rock/')->andReturn(7);
        Functions\when('get_post')->justReturn($this->post());

        $this->assertSame(7, artpress_webmcp_resolve_post(0, 'https://example.com/rock/')->ID);
    }

    // ----- Routes -----

    public function test_article_route_returns_404_for_hidden_post() {
        Functions\when('get_post')->justReturn($this->post(['post_status' => 'private']));

        $result = artpress_webmcp_rest_article(['id' => 7]);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('artpress_not_found', $result->code);
    }

    public function test_article_route_returns_full_article() {
        Functions\when('get_post')->justReturn($this->post());
        $this->stubArticleFunctions(1000, 1000 + 2 * DAY_IN_SECONDS);

        $this->assertSame([
            'id'                   => 7,
            'title'                => 'Rock & Roll',
            'url'                  => 'https://example.com/rock/',
            'published'            => '2026-01-01T00:00:00+00:00',
            'categories'           => ['Music & Arts'],
            'excerpt'              => 'Short …',
            'reading_time_minutes' => 1,
            'author'               => 'Jane Doe',
            'updated'              => '2026-01-05T00:00:00+00:00',
            'tags'                 => [],
            'content'              => 'Hello world',
        ], artpress_webmcp_rest_article(['id' => 7]));
    }

    public function test_article_hides_updated_date_for_minor_edits() {
        Functions\when('get_post')->justReturn($this->post());
        $this->stubArticleFunctions(1000, 1600);

        $this->assertNull(artpress_webmcp_rest_article(['id' => 7])['updated']);
    }

    public function test_articles_route_lists_summaries() {
        $this->stubArticleFunctions();
        \WP_Query::$queue[] = ['posts' => [$this->post(), $this->post(['ID' => 8])]];

        $result = artpress_webmcp_rest_articles(['search' => 'rock', 'limit' => 2]);

        $this->assertSame('rock', \WP_Query::$created[0]['s']);
        $this->assertSame(2, \WP_Query::$created[0]['posts_per_page']);
        $this->assertSame([7, 8], array_column($result, 'id'));
        $this->assertArrayNotHasKey('content', $result[0]);
    }

    public function test_related_route_uses_first_category_and_excludes_post() {
        Functions\when('get_post')->justReturn($this->post());
        Functions\when('get_the_category')->justReturn([new \WP_Term(['term_id' => 4]), new \WP_Term(['term_id' => 9])]);

        $this->assertSame([], artpress_webmcp_rest_related(['id' => 7]));

        $args = \WP_Query::$created[0];
        $this->assertSame([4], $args['category__in']);
        $this->assertSame([7], $args['post__not_in']);
        $this->assertSame(3, $args['posts_per_page']);
    }

    public function test_categories_route() {
        Functions\when('get_terms')->justReturn([
            new \WP_Term(['name' => 'World &amp; Politics', 'slug' => 'world', 'count' => 12]),
        ]);
        Functions\when('get_term_link')->justReturn('https://example.com/category/world/');

        $this->assertSame([
            ['name' => 'World & Politics', 'slug' => 'world', 'count' => 12, 'url' => 'https://example.com/category/world/'],
        ], artpress_webmcp_rest_categories());
    }

    // ----- Declarative forms -----

    private function searchBlockHtml(): string {
        return '<form role="search" method="get" action="https://example.com/" class="wp-block-search">'
            . '<label for="s1">Search</label><input id="s1" type="search" name="s" required />'
            . '<button type="submit">Search</button></form>';
    }

    public function test_search_form_untouched_when_disabled() {
        Functions\when('get_option')->justReturn([]);
        $this->assertSame($this->searchBlockHtml(), artpress_webmcp_annotate_search_form($this->searchBlockHtml()));
    }

    public function test_search_form_becomes_autosubmit_tool() {
        Functions\when('get_option')->justReturn(['webmcp' => true]);
        Functions\stubEscapeFunctions();

        $html = artpress_webmcp_annotate_search_form($this->searchBlockHtml());

        $this->assertMatchesRegularExpression('/<form toolname="search_site" tooldescription="[^"]+" toolautosubmit role="search"/', $html);
        $this->assertStringContainsString('<input toolparamdescription="Search keywords." id="s1"', $html);
        $this->assertSame($html, artpress_webmcp_annotate_search_form($html), 'Must not annotate twice.');
    }

    public function test_search_form_without_s_field_only_gets_form_attrs() {
        Functions\when('get_option')->justReturn(['webmcp' => true]);
        Functions\stubEscapeFunctions();

        $html = artpress_webmcp_annotate_search_form('<form><input name="q"></form>');

        $this->assertStringContainsString('toolname="search_site"', $html);
        $this->assertStringNotContainsString('toolparamdescription', $html);
    }

    public function test_form_attrs_without_autosubmit() {
        Functions\when('get_option')->justReturn(['webmcp' => true]);
        Functions\stubEscapeFunctions();

        $this->assertSame(
            ' toolname="subscribe_newsletter" tooldescription="Say &quot;hi&quot;"',
            artpress_webmcp_form_attrs('subscribe_newsletter', 'Say "hi"')
        );
        $this->assertSame(' toolparamdescription="Email"', artpress_webmcp_param_attr('Email'));
    }

    // ----- Origin trial -----

    public function test_origin_trial_meta() {
        Functions\stubEscapeFunctions();

        Functions\when('get_option')->justReturn(['webmcp' => true, 'webmcp_origin_trial' => 'AbC+/=']);
        $this->assertSame('<meta http-equiv="origin-trial" content="AbC+/=">' . "\n", artpress_webmcp_origin_trial_meta());

        Functions\when('get_option')->justReturn(['webmcp' => true]);
        $this->assertSame('', artpress_webmcp_origin_trial_meta());

        Functions\when('get_option')->justReturn(['webmcp' => false, 'webmcp_origin_trial' => 'AbC']);
        $this->assertSame('', artpress_webmcp_origin_trial_meta());
    }
}
