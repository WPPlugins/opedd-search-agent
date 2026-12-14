<?php
/**
 * Removing the plugin removes its settings (the site key, the pass secret and
 * the API key), what it noted on posts (the address each was sent under, the
 * last send error) and any send still queued.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('opedd_search_agent');
delete_post_meta_by_key('_opedd_search_agent_url');
delete_post_meta_by_key('_opedd_search_agent_error');
wp_unschedule_hook('opedd_search_agent_sync');
