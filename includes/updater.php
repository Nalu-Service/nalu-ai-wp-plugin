<?php
/**
 * Updates from noevora.ai through WordPress's own update system.
 *
 * The `Update URI` plugin header makes WordPress ask the `update_plugins_noevora.ai`
 * filter (instead of wordpress.org) whether a newer version exists. Updates then
 * show on the Plugins screen and work with one-click and automatic updates.
 *
 * Pushing a vX.Y.Z tag publishes the version there (.github/workflows/release.yml).
 */

defined('ABSPATH') || exit;

const NALU_AI_RELEASE_URL = 'https://noevora.ai/api/v1/wordpress-plugin';
const NALU_AI_RELEASE_TRANSIENT = 'nalu_ai_latest_release';

/**
 * Latest published release, cached for 6 hours (1 hour after a failed check).
 *
 * @return array{version: string, notes: string, published: string}|null
 */
function nalu_ai_get_latest_release() {
    $cached = get_site_transient(NALU_AI_RELEASE_TRANSIENT);

    if (is_array($cached)) {
        return empty($cached['version']) ? null : $cached;
    }

    $response = wp_remote_get(NALU_AI_RELEASE_URL, array('timeout' => 10));
    $body = json_decode(wp_remote_retrieve_body($response), true);
    $release = wp_remote_retrieve_response_code($response) === 200 && is_array($body) ? nalu_ai_parse_release($body) : null;

    if ($release === null) {
        error_log('[nalu-ai] Update check failed: ' . (is_wp_error($response)
            ? $response->get_error_message()
            : 'HTTP ' . wp_remote_retrieve_response_code($response)));

        set_site_transient(NALU_AI_RELEASE_TRANSIENT, array(), HOUR_IN_SECONDS);

        return null;
    }

    set_site_transient(NALU_AI_RELEASE_TRANSIENT, $release, 6 * HOUR_IN_SECONDS);

    return $release;
}

/** Reads Noevora's release response. Only an X.Y.Z version counts as an update. */
function nalu_ai_parse_release($body) {
    $version = isset($body['version']) && is_string($body['version']) ? $body['version'] : '';

    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        return null;
    }

    return array(
        'version' => $version,
        'notes' => isset($body['notes']) ? (string) $body['notes'] : '',
        'published' => isset($body['publishedAt']) ? (string) $body['publishedAt'] : '',
    );
}

/**
 * Asks Noevora for the latest release now instead of waiting for the cached check, and has
 * WordPress refresh its own update list so the new version can be installed right away.
 *
 * @return array{ok: bool, message: string, link?: array{url: string, label: string}}
 */
function nalu_ai_check_for_updates() {
    delete_site_transient(NALU_AI_RELEASE_TRANSIENT);
    wp_clean_plugins_cache(true);
    wp_update_plugins();

    $plugin_file = plugin_basename(NALU_AI_FILE);
    $updates = get_site_transient('update_plugins');

    if (isset($updates->response[$plugin_file])) {
        return array(
            'ok' => true,
            /* translators: 1: available version, 2: installed version */
            'message' => sprintf(__('Version %1$s is available. You have %2$s.', 'nalu-ai'), $updates->response[$plugin_file]->new_version, NALU_AI_VERSION),
            'link' => array(
                'url' => add_query_arg(array(
                    'action' => 'upgrade-plugin',
                    'plugin' => rawurlencode($plugin_file),
                    '_wpnonce' => wp_create_nonce('upgrade-plugin_' . $plugin_file),
                ), self_admin_url('update.php')),
                'label' => __('Update now', 'nalu-ai'),
            ),
        );
    }

    $release = nalu_ai_get_latest_release();

    // No release means Noevora could not be reached. A newer release that WordPress did not list
    // means its own update check failed. Neither may be reported as "up to date".
    if ($release === null || version_compare($release['version'], NALU_AI_VERSION, '>')) {
        return array(
            'ok' => false,
            'message' => __('Could not check for updates. Try again in a few minutes.', 'nalu-ai'),
        );
    }

    return array(
        'ok' => true,
        /* translators: %s: installed version */
        'message' => sprintf(__('You have the latest version (%s).', 'nalu-ai'), NALU_AI_VERSION),
    );
}

function nalu_ai_plugin_slug() {
    return dirname(plugin_basename(NALU_AI_FILE));
}

add_filter('update_plugins_noevora.ai', function ($update, $plugin_data, $plugin_file) {
    if ($plugin_file !== plugin_basename(NALU_AI_FILE)) {
        return $update;
    }

    $release = nalu_ai_get_latest_release();

    if ($release === null) {
        return $update;
    }

    // WordPress compares this version with the installed one and only offers it when newer.
    return array(
        'slug' => nalu_ai_plugin_slug(),
        'version' => $release['version'],
        'url' => 'https://noevora.ai',
        'package' => NALU_AI_RELEASE_URL . '/download',
        'icons' => array('default' => plugins_url('assets/img/noevora-icon.png', NALU_AI_FILE)),
    );
}, 10, 3);

// Content for the "View version x.y.z details" popup on the Plugins screen.
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || !isset($args->slug) || $args->slug !== nalu_ai_plugin_slug()) {
        return $result;
    }

    $release = nalu_ai_get_latest_release();
    $plugin = get_plugin_data(NALU_AI_FILE, false, false);

    return (object) array(
        'name' => $plugin['Name'],
        'slug' => nalu_ai_plugin_slug(),
        'version' => $release ? $release['version'] : $plugin['Version'],
        'author' => $plugin['Author'],
        'homepage' => 'https://noevora.ai',
        'last_updated' => $release ? $release['published'] : '',
        'download_link' => $release ? NALU_AI_RELEASE_URL . '/download' : '',
        'sections' => array(
            'description' => esc_html($plugin['Description']),
            'changelog' => $release && $release['notes'] !== ''
                ? nl2br(esc_html($release['notes']))
                : esc_html__('No release notes.', 'nalu-ai'),
        ),
    );
}, 10, 3);

// Runs on the unpacked release before it replaces the installed plugin.
add_filter('upgrader_source_selection', function ($source, $remote_source, $upgrader, $hook_extra = array()) {
    global $wp_filesystem;

    $plugin_file = plugin_basename(NALU_AI_FILE);

    if (empty($hook_extra['plugin']) || $hook_extra['plugin'] !== $plugin_file || is_wp_error($source)) {
        return $source;
    }

    if (file_exists(dirname(NALU_AI_FILE) . '/.git')) {
        // Updating deletes the plugin's folder, and with it any work that was never pushed.
        $result = new WP_Error('nalu_ai_git_checkout', __('This copy of Noevora is a Git checkout, and updating would delete it. Update it with Git instead.', 'nalu-ai'));
    } else {
        // Refuses a release that needs a newer PHP or WordPress than the site has. WordPress
        // skips this check for automatic updates and update.php links.
        $result = $upgrader->check_package($source);
    }

    // The release zip unpacks to nalu-ai/, but existing sites may have the plugin in another
    // folder (e.g. nalu-ai-wp-plugin-1.0.0 from a GitHub source download). Unpacking into a
    // different folder would change the plugin's path and leave it deactivated, so the update
    // is moved into the folder the site already uses.
    $desired = trailingslashit($remote_source) . nalu_ai_plugin_slug() . '/';

    if (!is_wp_error($result) && untrailingslashit($result) !== untrailingslashit($desired)) {
        $result = $wp_filesystem->move($result, $desired, true)
            ? $desired
            : new WP_Error('nalu_ai_update_rename_failed', __('Could not prepare the Noevora update.', 'nalu-ai'));
    }

    // By now WordPress has turned on maintenance mode (automatic updates) or deactivated the
    // plugin (update.php links). After a refusal it doesn't undo the second, and before 6.6
    // not the first either.
    if (is_wp_error($result)) {
        if (wp_doing_cron()) {
            $upgrader->maintenance_mode(false);
        } elseif (!is_plugin_active($plugin_file)) {
            activate_plugin($plugin_file, '', !empty($upgrader->skin->plugin_network_active), true);
        }
    }

    return $result;
}, 10, 4);

// Dashboard > Updates > "Check again" and finished updates skip the 6-hour cache.
add_action('upgrader_process_complete', function () {
    delete_site_transient(NALU_AI_RELEASE_TRANSIENT);
});

add_action('load-update-core.php', function () {
    if (!empty($_GET['force-check']) && current_user_can('update_plugins')) {
        delete_site_transient(NALU_AI_RELEASE_TRANSIENT);
    }
});
