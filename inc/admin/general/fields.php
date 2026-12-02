<?php
/**
 * ArtPress General Settings – Field Rendering
 */

function artpress_general_render_fields() {
    $opts = get_option('artpress_general', []);

    $subscribe_section      = $opts['subscribe_section'] ?? true;
    $share_buttons          = $opts['share_buttons'] ?? true;
    $share_facebook         = $opts['share_facebook'] ?? true;
    $share_x                = $opts['share_x'] ?? true;
    $share_linkedin         = $opts['share_linkedin'] ?? true;
    $infinite_article        = $opts['infinite_article'] ?? false;
    $infinite_article_limit  = $opts['infinite_article_limit'] ?? 5;
    $webmcp                  = $opts['webmcp'] ?? false;

    ?>
    <table class="form-table">
        <tr>
            <th scope="row">Subscribe Section</th>
            <td>
                <label>
                    <input type="checkbox" name="artpress_general[subscribe_section]" value="1" <?php checked($subscribe_section); ?>>
                    Show newsletter subscribe section in footer
                </label>
            </td>
        </tr>
        <tr>
            <th scope="row">Share Buttons</th>
            <td>
                <label>
                    <input type="checkbox" name="artpress_general[share_buttons]" value="1" <?php checked($share_buttons); ?>>
                    Show social share buttons on single posts
                </label>
                <fieldset style="margin-top: 10px; padding-left: 24px;">
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox" name="artpress_general[share_facebook]" value="1" <?php checked($share_facebook); ?>>
                        Facebook
                    </label>
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox" name="artpress_general[share_x]" value="1" <?php checked($share_x); ?>>
                        X (Twitter)
                    </label>
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox" name="artpress_general[share_linkedin]" value="1" <?php checked($share_linkedin); ?>>
                        LinkedIn
                    </label>
                </fieldset>
            </td>
        </tr>
        <tr>
            <th scope="row">Infinite Article</th>
            <td>
                <label>
                    <input type="checkbox" name="artpress_general[infinite_article]" value="1" <?php checked($infinite_article); ?>>
                    Auto-load next posts when scrolling on single posts
                </label>
                <fieldset style="margin-top: 10px; padding-left: 24px;">
                    <label style="display: block; margin-bottom: 8px;">
                        Max posts to load:
                        <input type="number" name="artpress_general[infinite_article_limit]" value="<?php echo esc_attr($infinite_article_limit); ?>" min="1" max="20" style="width: 60px;">
                    </label>
                </fieldset>
            </td>
        </tr>
        <tr>
            <th scope="row">WebMCP</th>
            <td>
                <label>
                    <input type="checkbox" name="artpress_general[webmcp]" value="1" <?php checked($webmcp); ?>>
                    Expose read-only tools to in-browser AI agents (search, latest, categories, read article)
                </label>
                <p class="description">Experimental browser API (Chrome, behind a flag / origin trial). Adds public read-only endpoints under <code>/wp-json/artpress/v1/</code>.</p>
            </td>
        </tr>
    </table>
    <?php
}
