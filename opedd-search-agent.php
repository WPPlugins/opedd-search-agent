<?php
/**
 * Plugin Name: Opedd Search Agent
 * Description: Your Opedd search agent: answers your readers' questions from your own articles, with links. Adds the chat button to every page, an optional box at the end of each post, an [opedd_search_agent] full search page (which can replace WordPress search), a short signed pass for your paying readers, and (with your Opedd API key) sends new and updated posts to Opedd as you publish them.
 * Version: 0.5.0
 * Requires at least: 6.3
 * Text Domain: opedd-search-agent
 * Author: Opedd
 * Author URI: https://opedd.com
 * License: GPLv2 or later
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('OPEDD_SEARCH_AGENT_VERSION', '0.5.0');
define('OPEDD_SEARCH_AGENT_WIDGET', 'https://search.opedd.com/widget.js');
define('OPEDD_SEARCH_AGENT_PASS_LIFETIME', 300); // seconds; Opedd accepts at most 600
define('OPEDD_SEARCH_AGENT_CONTENT_API', 'https://api.opedd.com/publishers-content');
// Retry a failed send after 1, 5, 15, 60 and 240 minutes, then give up (the
// posts list shows "Not sent to Opedd"; saving the post again sends it again).
define('OPEDD_SEARCH_AGENT_RETRY_MINUTES', array(1, 5, 15, 60, 240));

/** Settings: the site key (public), the pass secret and the API key (private, never shown again). */
function opedd_search_agent_options() {
    return wp_parse_args(get_option('opedd_search_agent', array()), array('site_key' => '', 'pass_secret' => '', 'api_key' => '', 'button' => '1', 'article_box' => '0', 'credit' => '0', 'results_page' => 0, 'replace_search' => '0'));
}

/**
 * The page holding [opedd_search_agent] (0.4.0), or '' when none is chosen
 * or it is not published.
 */
function opedd_search_agent_results_url() {
    $o = opedd_search_agent_options();
    $id = (int) $o['results_page'];
    if ($id <= 0 || get_post_status($id) !== 'publish') {
        return '';
    }
    return (string) get_permalink($id);
}

/**
 * Replace WordPress search (0.4.0): every search box on the site (?s=) goes
 * to the results page with the question, where the search agent answers it.
 * Off by default; with no results page chosen, WordPress search is untouched.
 */
add_action('template_redirect', function () {
    $o = opedd_search_agent_options();
    if ($o['replace_search'] !== '1' || $o['site_key'] === '' || !is_search() || is_admin()) {
        return;
    }
    $url = opedd_search_agent_results_url();
    $question = trim(get_search_query(false));
    if ($url === '' || $question === '') {
        return;
    }
    wp_safe_redirect(add_query_arg('q', rawurlencode($question), $url), 302);
    exit;
});

/**
 * Is the current reader a paying subscriber?
 *
 * Default: any logged-in WordPress user who can read. Sites whose subscribers
 * are not WordPress users (a membership plugin, Chargify, a custom sign-in)
 * decide here, e.g. in a small mu-plugin:
 *
 *   add_filter('opedd_search_agent_is_subscriber', function ($is, $user) {
 *       return my_site_reader_has_active_subscription();
 *   }, 10, 2);
 *
 * Nothing about the reader is sent to Opedd: only "yes, a subscriber".
 */
function opedd_search_agent_is_subscriber() {
    $user = wp_get_current_user();
    $default = $user && $user->exists() && user_can($user, 'read');
    return (bool) apply_filters('opedd_search_agent_is_subscriber', $default, $user);
}

function opedd_search_agent_b64url($bytes) {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/** osp1.<exp>.<nonce>.<sig>, sig = HMAC-SHA256(secret, "osp1.<site_key>.<exp>.<nonce>"). */
function opedd_search_agent_sign_pass($site_key, $secret) {
    $exp = time() + OPEDD_SEARCH_AGENT_PASS_LIFETIME;
    $nonce = opedd_search_agent_b64url(random_bytes(12));
    $sig = opedd_search_agent_b64url(hash_hmac('sha256', "osp1.{$site_key}.{$exp}.{$nonce}", $secret, true));
    return "osp1.{$exp}.{$nonce}.{$sig}";
}

/**
 * The chat box asks for a pass here (same site, the reader's own cookies).
 * Never cached: the answer depends on who is asking.
 */
function opedd_search_agent_pass_endpoint() {
    nocache_headers();
    header('Cache-Control: no-store, private');
    $o = opedd_search_agent_options();
    if ($o['site_key'] === '' || $o['pass_secret'] === '' || !opedd_search_agent_is_subscriber()) {
        status_header(204);
        exit;
    }
    wp_send_json(array('pass' => opedd_search_agent_sign_pass($o['site_key'], $o['pass_secret'])));
}
add_action('wp_ajax_opedd_search_agent_pass', 'opedd_search_agent_pass_endpoint');
add_action('wp_ajax_nopriv_opedd_search_agent_pass', 'opedd_search_agent_pass_endpoint');

/**
 * The chat box script, loaded the WordPress way (wp_enqueue_script; the
 * plugin directory refuses hand-written <script> tags). Its two settings
 * ride as data- attributes, which the script reads from itself.
 */
function opedd_search_agent_enqueue() {
    $o = opedd_search_agent_options();
    if ($o['site_key'] === '' || wp_script_is('opedd-search-agent', 'enqueued')) {
        return;
    }
    wp_enqueue_script('opedd-search-agent', OPEDD_SEARCH_AGENT_WIDGET, array(), OPEDD_SEARCH_AGENT_VERSION, array('in_footer' => true, 'strategy' => 'async'));
}

add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'opedd-search-agent') {
        return $tag;
    }
    $o = opedd_search_agent_options();
    // "Powered by Opedd" shows only if the site owner turned it on
    // (plugin directory guideline 10: credits are opt-in, off by default).
    $attrs = sprintf(
        ' data-site="%s" data-pass-url="%s" data-powered="%s"',
        esc_attr($o['site_key']),
        esc_url(admin_url('admin-ajax.php?action=opedd_search_agent_pass')),
        $o['credit'] === '1' ? '1' : '0'
    );
    // With a results page, the button and end-of-post box send readers there.
    $results = opedd_search_agent_results_url();
    if ($results !== '') {
        $attrs .= sprintf(' data-results-url="%s"', esc_url($results));
    }
    return preg_replace('/<script\b/', '<script' . $attrs, $tag, 1);
}, 10, 2);

// The button on every page, and the end-of-post box, both need the script.
add_action('wp_enqueue_scripts', function () {
    $o = opedd_search_agent_options();
    if ($o['button'] === '1' || $o['article_box'] === '1') {
        opedd_search_agent_enqueue();
    }
});

/**
 * The box at the end of each post (0.2.0). It only shows when the publisher
 * also switched it on in the Opedd dashboard (Search agent → Settings →
 * Branding); otherwise the empty placeholder stays invisible.
 */
add_filter('the_content', function ($content) {
    $o = opedd_search_agent_options();
    if ($o['article_box'] !== '1' || $o['site_key'] === '' || !is_singular('post') || !in_the_loop() || !is_main_query()) {
        return $content;
    }
    return $content . '<div data-opedd-ask="article"></div>';
});

/**
 * [opedd_search_agent]: the full search page; put it on a page called
 * "Search". [opedd_ask] is the same, from the plugin's first name.
 */
function opedd_search_agent_page_shortcode() {
    opedd_search_agent_enqueue(); // printed in the footer; one script even with the button on
    return '<div data-opedd-ask="page"></div>';
}
add_shortcode('opedd_search_agent', 'opedd_search_agent_page_shortcode');
add_shortcode('opedd_ask', 'opedd_search_agent_page_shortcode');

/* ── Send posts to Opedd as they are published (0.5.0) ─────────────────── */
//
// With an Opedd API key saved, a published or edited post is sent to Opedd
// within a minute, so the search agent can answer from it straight away
// (before 0.5.0 a site sent its posts on its own schedule, often daily). A
// post taken off the site (draft, private, pending, scheduled, trash or
// deleted) is taken out of search; put back, it returns. Everything runs in
// the background (WP-Cron): saving a post never waits for Opedd.

/** Post types that are articles. Filterable, e.g. to add a custom "analysis" type. */
function opedd_search_agent_post_types() {
    return (array) apply_filters('opedd_search_agent_post_types', array('post'));
}

/**
 * Who may read the full article: 'everyone', 'only_free' (free sign-up) or
 * 'only_paid'. Unknown by default (Opedd then follows your Search agent
 * setting for unlabelled articles). A membership plugin decides here:
 *
 *   add_filter('opedd_search_agent_audience', function ($audience, $post) {
 *       return my_post_is_paywalled($post) ? 'only_paid' : 'everyone';
 *   }, 10, 2);
 */
function opedd_search_agent_audience($post) {
    $a = apply_filters('opedd_search_agent_audience', null, $post);
    return in_array($a, array('everyone', 'only_free', 'only_paid'), true) ? $a : null;
}

/** The article as Opedd's content API takes it (publishers-content). */
function opedd_search_agent_article($post) {
    $url = (string) get_permalink($post);
    $article = array(
        'title' => wp_strip_all_tags(get_the_title($post)),
        'url' => $url,
        'html_body' => (string) apply_filters('the_content', $post->post_content),
        'published_at' => gmdate('Y-m-d\TH:i:s\Z', (int) get_post_time('U', true, $post)),
    );
    $excerpt = trim(wp_strip_all_tags(get_the_excerpt($post)));
    if ($excerpt !== '') {
        $article['description'] = mb_substr($excerpt, 0, 500);
    }
    $author = get_the_author_meta('display_name', (int) $post->post_author);
    if ($author) {
        $article['author'] = mb_substr($author, 0, 200);
    }
    $thumb = get_the_post_thumbnail_url($post, 'large');
    if ($thumb && strpos($thumb, 'https://') === 0) {
        $article['thumbnail_url'] = $thumb;
    }
    $tags = wp_get_post_tags($post->ID, array('fields' => 'names'));
    if (!is_wp_error($tags) && $tags) {
        $article['tags'] = array_slice(array_map(function ($t) { return mb_substr($t, 0, 80); }, $tags), 0, 20);
    }
    $cats = get_the_category($post->ID);
    if ($cats) {
        $article['category'] = $cats[0]->name;
    }
    $audience = opedd_search_agent_audience($post);
    if ($audience) {
        $article['audience'] = $audience;
    }
    return $article;
}

/** Queue one send in the background (attempt 0 now, later attempts after a back-off). */
function opedd_search_agent_queue($post_id, $action, $url, $attempt = 0) {
    $args = array((int) $post_id, $action, (string) $url, (int) $attempt);
    if (!wp_next_scheduled('opedd_search_agent_sync', $args)) {
        $delay = $attempt === 0 ? 0 : 60 * OPEDD_SEARCH_AGENT_RETRY_MINUTES[$attempt - 1];
        wp_schedule_single_event(time() + $delay, 'opedd_search_agent_sync', $args);
    }
}

add_action('transition_post_status', function ($new, $old, $post) {
    $o = opedd_search_agent_options();
    if ($o['api_key'] === '' || !in_array($post->post_type, opedd_search_agent_post_types(), true)) {
        return;
    }
    if (wp_is_post_revision($post) || wp_is_post_autosave($post)) {
        return;
    }
    if ($new === 'publish') {
        // New, edited, or back on the site: send it. Coming back from draft
        // or trash, also put it back in search.
        opedd_search_agent_queue($post->ID, $old === 'publish' ? 'upsert' : 'upsert_republish', '');
    } elseif ($old === 'publish') {
        // Taken off the site. The address it was sent under (a trashed post's
        // own address changes), else the current one.
        $url = (string) get_post_meta($post->ID, '_opedd_search_agent_url', true);
        opedd_search_agent_queue($post->ID, 'unpublish', $url !== '' ? $url : (string) get_permalink($post));
    }
}, 10, 3);

// Deleted outright without passing through the trash.
add_action('before_delete_post', function ($post_id) {
    $o = opedd_search_agent_options();
    $url = (string) get_post_meta($post_id, '_opedd_search_agent_url', true);
    if ($o['api_key'] !== '' && $url !== '' && get_post_status($post_id) === 'publish') {
        opedd_search_agent_queue($post_id, 'unpublish', $url);
    }
});

/** POST to the content API. Returns true, or a WP_Error whose data says whether to retry. */
function opedd_search_agent_post($api_key, $body) {
    $res = wp_remote_post(OPEDD_SEARCH_AGENT_CONTENT_API, array(
        'timeout' => 20,
        'headers' => array('Authorization' => 'Bearer ' . $api_key, 'Content-Type' => 'application/json'),
        'body' => wp_json_encode($body),
    ));
    if (is_wp_error($res)) {
        return new WP_Error('opedd_network', $res->get_error_message(), array('retry' => true));
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    if ($code >= 200 && $code < 300) {
        return true;
    }
    $json = json_decode(wp_remote_retrieve_body($res), true);
    $message = isset($json['error']['message']) ? $json['error']['message'] : ('HTTP ' . $code);
    // Busy or down: try again later. A refused article (bad key, invalid
    // field, unverified publication) won't change on its own: no retry.
    return new WP_Error('opedd_http_' . $code, $message, array('retry' => $code === 429 || $code >= 500));
}

add_action('opedd_search_agent_sync', function ($post_id, $action, $url, $attempt) {
    $o = opedd_search_agent_options();
    if ($o['api_key'] === '') {
        return;
    }
    $post = get_post($post_id);
    if ($action === 'unpublish') {
        $result = $url !== '' ? opedd_search_agent_post($o['api_key'], array('action' => 'unpublish', 'urls' => array($url))) : true;
    } else {
        // The post may have changed since it was queued: send what it is now.
        if (!$post || $post->post_status !== 'publish') {
            return;
        }
        $article = opedd_search_agent_article($post);
        $result = opedd_search_agent_post($o['api_key'], array('articles' => array($article)));
        if ($result === true) {
            update_post_meta($post_id, '_opedd_search_agent_url', $article['url']);
            if ($action === 'upsert_republish') {
                $result = opedd_search_agent_post($o['api_key'], array('action' => 'republish', 'urls' => array($article['url'])));
            }
        }
    }
    if ($result === true) {
        delete_post_meta($post_id, '_opedd_search_agent_error');
        return;
    }
    $data = $result->get_error_data();
    if (!empty($data['retry']) && $attempt < count(OPEDD_SEARCH_AGENT_RETRY_MINUTES)) {
        opedd_search_agent_queue($post_id, $action, $url, $attempt + 1);
        return;
    }
    if ($post) {
        update_post_meta($post_id, '_opedd_search_agent_error', mb_substr($result->get_error_message(), 0, 300));
    }
}, 10, 4);

// The posts list says when Opedd refused a post.
add_filter('display_post_states', function ($states, $post) {
    if (get_post_meta($post->ID, '_opedd_search_agent_error', true)) {
        $states['opedd_search_agent'] = esc_html__('Not sent to Opedd', 'opedd-search-agent');
    }
    return $states;
}, 10, 2);

register_deactivation_hook(__FILE__, function () {
    wp_unschedule_hook('opedd_search_agent_sync');
});

/* ── Settings page ─────────────────────────────────────────────────────── */

add_action('admin_menu', function () {
    add_options_page('Opedd Search Agent', 'Opedd Search Agent', 'manage_options', 'opedd-search-agent', 'opedd_search_agent_settings_page');
});

add_action('admin_init', function () {
    register_setting('opedd_search_agent', 'opedd_search_agent', array(
        'type' => 'array',
        'sanitize_callback' => function ($in) {
            $old = opedd_search_agent_options();
            $key = isset($in['site_key']) ? trim($in['site_key']) : '';
            $secret = isset($in['pass_secret']) ? trim($in['pass_secret']) : '';
            $api_key = isset($in['api_key']) ? trim($in['api_key']) : '';
            return array(
                'site_key' => preg_match('/^ss_[0-9a-f]{24}$/', $key) ? $key : '',
                // Left empty = keep the saved one (it is never shown again).
                'pass_secret' => $secret === '' ? $old['pass_secret'] : (preg_match('/^ssps_[A-Za-z0-9_-]{20,}$/', $secret) ? $secret : $old['pass_secret']),
                // Same rule as the pass secret; "remove" clears it (and stops sending posts).
                'api_key' => !empty($in['api_key_remove']) ? '' : ($api_key === '' ? $old['api_key'] : (preg_match('/^opedd_(sk|pub)_[0-9a-f]{32}$/', $api_key) ? $api_key : $old['api_key'])),
                'button' => empty($in['button']) ? '0' : '1',
                'article_box' => empty($in['article_box']) ? '0' : '1',
                'credit' => empty($in['credit']) ? '0' : '1',
                'results_page' => isset($in['results_page']) ? absint($in['results_page']) : 0,
                'replace_search' => empty($in['replace_search']) ? '0' : '1',
            );
        },
    ));
});

function opedd_search_agent_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $o = opedd_search_agent_options();
    ?>
    <div class="wrap">
        <h1>Opedd Search Agent</h1>
        <p>Copy these from the Search agent page of your Opedd dashboard.</p>
        <form method="post" action="options.php">
            <?php settings_fields('opedd_search_agent'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="opedd_search_agent_site_key">Site key</label></th>
                    <td><input id="opedd_search_agent_site_key" name="opedd_search_agent[site_key]" type="text" class="regular-text" value="<?php echo esc_attr($o['site_key']); ?>" placeholder="ss_…"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="opedd_search_agent_pass_secret">Pass secret</label></th>
                    <td>
                        <input id="opedd_search_agent_pass_secret" name="opedd_search_agent[pass_secret]" type="password" class="regular-text" value="" autocomplete="off" placeholder="<?php echo $o['pass_secret'] !== '' ? esc_attr__('Saved. Paste a new one to replace it.', 'opedd-search-agent') : 'ssps_…'; ?>">
                        <p class="description">Only needed when search is for subscribers only.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="opedd_search_agent_api_key">API key</label></th>
                    <td>
                        <input id="opedd_search_agent_api_key" name="opedd_search_agent[api_key]" type="password" class="regular-text" value="" autocomplete="off" placeholder="<?php echo $o['api_key'] !== '' ? esc_attr__('Saved. Paste a new one to replace it.', 'opedd-search-agent') : 'opedd_sk_…'; ?>">
                        <p class="description">Optional. Sends each post to Opedd as you publish, edit or unpublish it, so the search agent answers from it straight away. Create one in Opedd, Settings, Developers.</p>
                        <?php if ($o['api_key'] !== '') : ?>
                            <label><input name="opedd_search_agent[api_key_remove]" type="checkbox" value="1"> Remove the saved key</label>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Chat button</th>
                    <td><label><input name="opedd_search_agent[button]" type="checkbox" value="1" <?php checked($o['button'], '1'); ?>> Show the chat button on every page</label></td>
                </tr>
                <tr>
                    <th scope="row">End of posts</th>
                    <td>
                        <label><input name="opedd_search_agent[article_box]" type="checkbox" value="1" <?php checked($o['article_box'], '1'); ?>> Add a "Questions about this story?" box at the end of each post</label>
                        <p class="description">Also switch it on in your Opedd dashboard: Search agent, Settings, Branding.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="opedd_search_agent_results_page">Search page</label></th>
                    <td>
                        <?php wp_dropdown_pages(array(
                            'name' => 'opedd_search_agent[results_page]',
                            'id' => 'opedd_search_agent_results_page',
                            'selected' => (int) $o['results_page'],
                            'show_option_none' => esc_html__('None', 'opedd-search-agent'),
                            'option_none_value' => '0',
                        )); ?>
                        <p class="description">A page containing [opedd_search_agent]. Answers open there.</p>
                        <label><input name="opedd_search_agent[replace_search]" type="checkbox" value="1" <?php checked($o['replace_search'], '1'); ?>> Use it for your site's search box</label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Credit</th>
                    <td><label><input name="opedd_search_agent[credit]" type="checkbox" value="1" <?php checked($o['credit'], '1'); ?>> Show "Powered by Opedd" at the bottom of the chat box</label></td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <p>For a full search page, add a page called "Search" containing <code>[opedd_search_agent]</code>.</p>
    </div>
    <?php
}
