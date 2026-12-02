<?php
/**
 * ArtPress General Settings – Registration & Sanitization
 */

add_action('admin_init', function () {
    register_setting('artpress_general', 'artpress_general', [
        'type'              => 'array',
        'sanitize_callback' => 'artpress_general_sanitize',
    ]);
});

function artpress_general_sanitize($input) {
    $clean = [];

    $clean['subscribe_section'] = !empty($input['subscribe_section']);
    $clean['share_buttons']     = !empty($input['share_buttons']);
    $clean['share_facebook']    = !empty($input['share_facebook']);
    $clean['share_x']           = !empty($input['share_x']);
    $clean['share_linkedin']    = !empty($input['share_linkedin']);

    $clean['infinite_article']       = !empty($input['infinite_article']);
    $clean['infinite_article_limit'] = isset($input['infinite_article_limit'])
        ? max(1, min(20, intval($input['infinite_article_limit'])))
        : 5;

    $clean['webmcp']              = !empty($input['webmcp']);
    $clean['webmcp_origin_trial'] = artpress_sanitize_origin_trial_token($input['webmcp_origin_trial'] ?? '');

    return $clean;
}

/**
 * Chrome origin-trial tokens are base64; drop anything else (whitespace, quotes, tags).
 *
 * @param mixed $token Raw token.
 */
function artpress_sanitize_origin_trial_token($token): string {
    return (string) preg_replace('#[^A-Za-z0-9+/=]#', '', (string) $token);
}
