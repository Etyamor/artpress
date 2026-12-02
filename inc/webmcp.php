<?php
/**
 * WebMCP – read-only REST data for the browser tools in resources/scripts/modules/webmcp.ts.
 *
 * The front end registers WebMCP tools (document.modelContext.registerTool) that let an
 * in-browser AI agent search and read articles. They fetch compact, plain-text JSON from
 * the `artpress/v1` routes below instead of scraping the page or using /wp/v2 (smaller
 * payloads, reading time and category names included, works when /wp/v2 is locked down).
 *
 * Everything is public, GET-only and limited to published, non-password-protected posts.
 * Off by default: General → "WebMCP" (filter `artpress_webmcp_enabled`).
 */

const ARTPRESS_WEBMCP_NAMESPACE = 'artpress/v1';
const ARTPRESS_WEBMCP_MAX_LIMIT = 20;

/**
 * Whether the WebMCP tools and their REST routes are enabled.
 */
function artpress_webmcp_enabled(): bool {
    $opts = get_option('artpress_general', []);

    return (bool) apply_filters('artpress_webmcp_enabled', !empty($opts['webmcp']));
}

add_action('rest_api_init', function () {
    if (!artpress_webmcp_enabled()) {
        return;
    }
    artpress_webmcp_register_routes();
});

/**
 * Register the read-only routes.
 */
function artpress_webmcp_register_routes(): void {
    $limit_arg = [
        'type'    => 'integer',
        'minimum' => 1,
        'maximum' => ARTPRESS_WEBMCP_MAX_LIMIT,
    ];
    $date_arg  = [
        'type'    => 'string',
        'pattern' => '^\d{4}-\d{2}-\d{2}$',
    ];

    register_rest_route(ARTPRESS_WEBMCP_NAMESPACE, '/articles', [
        'methods'             => 'GET',
        'callback'            => 'artpress_webmcp_rest_articles',
        'permission_callback' => '__return_true',
        'args'                => [
            'search'   => ['type' => 'string'],
            'category' => ['type' => 'string'],
            'tag'      => ['type' => 'string'],
            'after'    => $date_arg,
            'before'   => $date_arg,
            'limit'    => $limit_arg,
        ],
    ]);

    register_rest_route(ARTPRESS_WEBMCP_NAMESPACE, '/article', [
        'methods'             => 'GET',
        'callback'            => 'artpress_webmcp_rest_article',
        'permission_callback' => '__return_true',
        'args'                => [
            'id'  => ['type' => 'integer', 'minimum' => 1],
            'url' => ['type' => 'string', 'format' => 'uri'],
        ],
    ]);

    register_rest_route(ARTPRESS_WEBMCP_NAMESPACE, '/related', [
        'methods'             => 'GET',
        'callback'            => 'artpress_webmcp_rest_related',
        'permission_callback' => '__return_true',
        'args'                => [
            'id'    => ['type' => 'integer', 'minimum' => 1, 'required' => true],
            'limit' => $limit_arg,
        ],
    ]);

    register_rest_route(ARTPRESS_WEBMCP_NAMESPACE, '/categories', [
        'methods'             => 'GET',
        'callback'            => 'artpress_webmcp_rest_categories',
        'permission_callback' => '__return_true',
    ]);
}

/**
 * Clamp a requested result count to 1..ARTPRESS_WEBMCP_MAX_LIMIT.
 *
 * @param mixed $limit   Requested limit.
 * @param int   $default Used when empty.
 */
function artpress_webmcp_limit($limit, int $default = 10): int {
    if (null === $limit || '' === $limit) {
        return $default;
    }

    return max(1, min(ARTPRESS_WEBMCP_MAX_LIMIT, (int) $limit));
}

/**
 * Build WP_Query args for an article listing.
 *
 * @param array $params search, category (slug), tag (slug), after/before (Y-m-d, inclusive), limit.
 */
function artpress_webmcp_query_args(array $params): array {
    $args = [
        'post_type'           => 'post',
        'post_status'         => 'publish',
        'has_password'        => false,
        'ignore_sticky_posts' => true,
        'no_found_rows'       => true,
        'posts_per_page'      => artpress_webmcp_limit($params['limit'] ?? null),
    ];

    $search = trim((string) ($params['search'] ?? ''));
    if ('' !== $search) {
        $args['s'] = $search;
    }

    $category = sanitize_title((string) ($params['category'] ?? ''));
    if ('' !== $category) {
        $args['category_name'] = $category;
    }

    $tag = sanitize_title((string) ($params['tag'] ?? ''));
    if ('' !== $tag) {
        $args['tag'] = $tag;
    }

    $range = [];
    foreach (['after', 'before'] as $key) {
        $date = (string) ($params[$key] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $range[$key] = $date;
        }
    }
    if ($range) {
        $range['inclusive'] = true;
        $args['date_query'] = [$range];
    }

    return $args;
}

/**
 * Convert post HTML to readable plain text, keeping paragraph breaks.
 *
 * Works on the raw post_content (no `the_content` filter), so ads injected by plugins
 * and other filter output never reach the agent.
 *
 * @param string $html Post content.
 */
function artpress_webmcp_plain_text(string $html): string {
    $html = strip_shortcodes($html);
    $html = preg_replace('#<br\s*/?>#i', "\n", $html);
    $html = preg_replace('#</(p|h[1-6]|li|blockquote|div|figure|figcaption|pre|tr|table|ul|ol)>#i', "$0\n\n", $html);
    $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
    $text = preg_replace('/ *\n */', "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);

    return trim($text);
}

/**
 * Term names of a post in a taxonomy.
 *
 * @param WP_Post $post     Post.
 * @param string  $taxonomy Taxonomy.
 */
function artpress_webmcp_term_names(WP_Post $post, string $taxonomy): array {
    $terms = get_the_terms($post, $taxonomy);
    if (!is_array($terms)) {
        return [];
    }

    return array_values(array_map(static function ($term) {
        return html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }, $terms));
}

/**
 * Compact representation used by listings.
 *
 * @param WP_Post $post Post.
 */
function artpress_webmcp_article_summary(WP_Post $post): array {
    return [
        'id'                   => (int) $post->ID,
        'title'                => html_entity_decode(get_the_title($post), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'url'                  => get_permalink($post),
        'published'            => get_post_time('c', true, $post),
        'categories'           => artpress_webmcp_term_names($post, 'category'),
        'excerpt'              => html_entity_decode(wp_strip_all_tags(get_the_excerpt($post)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'reading_time_minutes' => artpress_reading_minutes($post),
    ];
}

/**
 * Full article: summary + author, tags, updated date and plain-text body.
 *
 * @param WP_Post $post Post.
 */
function artpress_webmcp_article_full(WP_Post $post): array {
    $published = (int) get_post_time('U', true, $post);
    $modified  = (int) get_post_modified_time('U', true, $post);

    $article = artpress_webmcp_article_summary($post) + [
        'author'  => html_entity_decode(get_the_author_meta('display_name', (int) $post->post_author), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'updated' => artpress_show_updated_date($published, $modified) ? get_post_modified_time('c', true, $post) : null,
        'tags'    => artpress_webmcp_term_names($post, 'post_tag'),
        'content' => artpress_webmcp_plain_text((string) $post->post_content),
    ];

    return (array) apply_filters('artpress_webmcp_article', $article, $post);
}

/**
 * Whether a post may be exposed: published, public post type `post`, no password.
 *
 * @param mixed $post Candidate.
 */
function artpress_webmcp_is_public_post($post): bool {
    return $post instanceof WP_Post
        && 'post' === $post->post_type
        && 'publish' === ($post->post_status ?? '')
        && '' === (string) ($post->post_password ?? '');
}

/**
 * Resolve a post from an id or a same-site URL.
 *
 * @param mixed $id  Post id.
 * @param mixed $url Permalink.
 * @return WP_Post|null
 */
function artpress_webmcp_resolve_post($id, $url) {
    $id = (int) $id;
    if ($id <= 0 && is_string($url) && '' !== $url) {
        $id = (int) url_to_postid($url);
    }
    if ($id <= 0) {
        return null;
    }

    $post = get_post($id);

    return artpress_webmcp_is_public_post($post) ? $post : null;
}

/**
 * Error returned when no public article matches.
 */
function artpress_webmcp_not_found(): WP_Error {
    return new WP_Error('artpress_not_found', __('Article not found.', 'artpress'), ['status' => 404]);
}

/**
 * GET /articles.
 *
 * @param WP_REST_Request|array $request Request.
 */
function artpress_webmcp_rest_articles($request): array {
    $query = new WP_Query(artpress_webmcp_query_args([
        'search'   => $request['search'] ?? '',
        'category' => $request['category'] ?? '',
        'tag'      => $request['tag'] ?? '',
        'after'    => $request['after'] ?? '',
        'before'   => $request['before'] ?? '',
        'limit'    => $request['limit'] ?? null,
    ]));

    return array_map('artpress_webmcp_article_summary', $query->posts);
}

/**
 * GET /article?id=|url=.
 *
 * @param WP_REST_Request|array $request Request.
 * @return array|WP_Error
 */
function artpress_webmcp_rest_article($request) {
    $post = artpress_webmcp_resolve_post($request['id'] ?? 0, $request['url'] ?? '');

    return $post ? artpress_webmcp_article_full($post) : artpress_webmcp_not_found();
}

/**
 * GET /related?id= – same rule as template-parts/single/related-posts.php (first category).
 *
 * @param WP_REST_Request|array $request Request.
 * @return array|WP_Error
 */
function artpress_webmcp_rest_related($request) {
    $post = artpress_webmcp_resolve_post($request['id'] ?? 0, '');
    if (!$post) {
        return artpress_webmcp_not_found();
    }

    $cats = get_the_category($post->ID);
    if (empty($cats)) {
        return [];
    }

    $query = new WP_Query([
        'post_type'           => 'post',
        'post_status'         => 'publish',
        'has_password'        => false,
        'category__in'        => [$cats[0]->term_id],
        'post__not_in'        => [$post->ID],
        'posts_per_page'      => artpress_webmcp_limit($request['limit'] ?? null, 3),
        'ignore_sticky_posts' => true,
        'no_found_rows'       => true,
    ]);

    return array_map('artpress_webmcp_article_summary', $query->posts);
}

/**
 * GET /categories – non-empty categories, most posts first.
 */
function artpress_webmcp_rest_categories(): array {
    $terms = get_terms([
        'taxonomy'   => 'category',
        'hide_empty' => true,
        'orderby'    => 'count',
        'order'      => 'DESC',
    ]);
    if (!is_array($terms)) {
        return [];
    }

    return array_values(array_map(static function ($term) {
        $url = get_term_link($term);

        return [
            'name'  => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'slug'  => $term->slug,
            'count' => (int) $term->count,
            'url'   => is_string($url) ? $url : '',
        ];
    }, $terms));
}
