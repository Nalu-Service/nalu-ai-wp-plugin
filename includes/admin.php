<?php
/**
 * The Noevora screen (its own item in the admin sidebar) and its "Test connection" and
 * "Check for updates" actions (AJAX, with a form-post fallback when JavaScript is off).
 */

defined('ABSPATH') || exit;

const NALU_AI_SETTINGS_PAGE = 'noevora';

function nalu_ai_settings_page_url() {
    return admin_url('admin.php?page=' . NALU_AI_SETTINGS_PAGE);
}

add_action('admin_menu', function () {
    add_menu_page(
        __('Noevora', 'nalu-ai'),
        __('Noevora', 'nalu-ai'),
        'manage_options',
        NALU_AI_SETTINGS_PAGE,
        'nalu_ai_render_settings_page',
        // One color, as a data URI, so WordPress recolors it to match the admin color scheme.
        'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(dirname(NALU_AI_FILE) . '/assets/img/noevora-menu.svg')),
        58
    );
});

// Up to 2.1.x the screen was Settings > Nalu AI. Bookmarks to it still work.
add_action('admin_page_access_denied', function () {
    if (isset($_GET['page']) && $_GET['page'] === 'nalu-ai-settings' && current_user_can('manage_options')) {
        wp_safe_redirect(nalu_ai_settings_page_url());
        exit;
    }
});

add_filter('plugin_action_links_' . plugin_basename(NALU_AI_FILE), function ($links) {
    array_unshift($links, sprintf(
        '<a href="%s">%s</a>',
        esc_url(nalu_ai_settings_page_url()),
        esc_html__('Settings', 'nalu-ai')
    ));

    return $links;
});

function nalu_ai_settings_fields() {
    return array(
        'base_url' => array(
            'label' => __('Noevora URL', 'nalu-ai'),
            'type' => 'url',
            'placeholder' => 'https://noevora.ai',
            'description' => __('The Noevora app your agent lives in. Visitors\' browsers load the chat from here.', 'nalu-ai'),
        ),
        'agent_slug' => array(
            'label' => __('Agent slug', 'nalu-ai'),
            'type' => 'text',
            'description' => __('Case-sensitive. Copy it exactly.', 'nalu-ai'),
        ),
        'client_id' => array(
            'label' => __('Client ID', 'nalu-ai'),
            'type' => 'text',
        ),
        'client_secret' => array(
            'label' => __('Client secret', 'nalu-ai'),
            'type' => 'secret',
        ),
        'server_base_url' => array(
            'label' => __('Server-side Noevora URL', 'nalu-ai'),
            'type' => 'url',
            'placeholder' => 'http://host.docker.internal:3000',
            'description' => __('Used only by WordPress to request widget tokens, for setups where WordPress cannot reach the Noevora URL above, such as WordPress running in Docker.', 'nalu-ai'),
        ),
        'width' => array(
            'label' => __('Width', 'nalu-ai'),
            'type' => 'text',
            'placeholder' => '500px',
        ),
        'height' => array(
            'label' => __('Height', 'nalu-ai'),
            'type' => 'text',
            'placeholder' => '600px',
        ),
    );
}

function nalu_ai_render_field($key) {
    $field = nalu_ai_settings_fields()[$key];
    $value = nalu_ai_get_stored_settings()[$key];
    $id = "nalu_ai_{$key}";
    $description = isset($field['description']) ? $field['description'] : '';
    $attributes = array(
        'type' => $field['type'],
        'id' => $id,
        'name' => NALU_AI_SETTINGS_OPTION . "[{$key}]",
        'value' => $value,
        'placeholder' => isset($field['placeholder']) ? $field['placeholder'] : '',
    );

    if ($field['type'] === 'secret') {
        // The saved secret is never printed into the page.
        $attributes = array_merge($attributes, array(
            'type' => 'password',
            'value' => '',
            'autocomplete' => 'new-password',
            'placeholder' => $value !== '' ? __('Saved. Leave blank to keep it.', 'nalu-ai') : '',
        ));
        $description = __('To keep it out of the database, define <code>NALU_AI_CLIENT_SECRET</code> in wp-config.php instead.', 'nalu-ai');

        if (nalu_ai_secret_is_constant()) {
            unset($attributes['name']);
            $attributes['disabled'] = 'disabled';
            $attributes['placeholder'] = '••••••••';
            $description = __('Set by <code>NALU_AI_CLIENT_SECRET</code> in wp-config.php.', 'nalu-ai');
        }
    }

    if ($description !== '') {
        $attributes['aria-describedby'] = "{$id}_description";
    }
    ?>
    <div class="noevora-field">
        <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($field['label']); ?></label>
        <input<?php foreach ($attributes as $name => $attribute) { printf(' %s="%s"', esc_attr($name), esc_attr($attribute)); } ?> />
        <?php if ($description !== '') : ?>
            <p class="description" id="<?php echo esc_attr("{$id}_description"); ?>"><?php echo wp_kses($description, array('code' => array())); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Table of extra agents: the saved ones plus one empty row for adding another. "Add another
 * agent" appends more empty rows (without JavaScript, saving adds a fresh empty row instead).
 * Clearing a row's slug removes that agent. Saved secrets are never printed into the page.
 */
function nalu_ai_render_extra_agents($agents) {
    $agents = is_array($agents) ? array_values($agents) : array();
    $empty = array('agent_slug' => '', 'client_id' => '', 'client_secret' => '');
    $rows = array_merge($agents, array($empty));
    ?>
    <table class="nalu-ai-agents">
        <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Agent slug', 'nalu-ai'); ?></th>
                <th scope="col"><?php esc_html_e('Client ID', 'nalu-ai'); ?></th>
                <th scope="col"><?php esc_html_e('Client secret', 'nalu-ai'); ?></th>
            </tr>
        </thead>
        <tbody data-nalu-ai-agent-rows data-next-index="<?php echo esc_attr(count($rows)); ?>">
            <?php foreach ($rows as $index => $agent) : ?>
                <?php nalu_ai_render_extra_agent_row($index, $agent); ?>
            <?php endforeach; ?>
        </tbody>
    </table>
    <template data-nalu-ai-agent-row-template>
        <?php nalu_ai_render_extra_agent_row('__INDEX__', $empty); ?>
    </template>
    <p>
        <button type="button" class="button" data-nalu-ai-add-agent hidden>
            <?php esc_html_e('Add another agent', 'nalu-ai'); ?>
        </button>
    </p>
    <p class="description"><?php esc_html_e('Clear a slug to remove that agent.', 'nalu-ai'); ?></p>
    <?php
}

function nalu_ai_render_extra_agent_row($index, $agent) {
    $name = NALU_AI_SETTINGS_OPTION . "[extra_agents][{$index}]";
    $is_saved = $agent['agent_slug'] !== '';
    ?>
    <tr>
        <td data-label="<?php esc_attr_e('Agent slug', 'nalu-ai'); ?>">
            <input type="text"
                aria-label="<?php esc_attr_e('Agent slug', 'nalu-ai'); ?>"
                name="<?php echo esc_attr("{$name}[agent_slug]"); ?>"
                value="<?php echo esc_attr($agent['agent_slug']); ?>"
                placeholder="<?php echo $is_saved ? '' : esc_attr__('Add an agent…', 'nalu-ai'); ?>" />
        </td>
        <td data-label="<?php esc_attr_e('Client ID', 'nalu-ai'); ?>">
            <input type="text"
                aria-label="<?php esc_attr_e('Client ID', 'nalu-ai'); ?>"
                name="<?php echo esc_attr("{$name}[client_id]"); ?>"
                value="<?php echo esc_attr($agent['client_id']); ?>" />
        </td>
        <td data-label="<?php esc_attr_e('Client secret', 'nalu-ai'); ?>">
            <input type="password" autocomplete="new-password"
                aria-label="<?php esc_attr_e('Client secret', 'nalu-ai'); ?>"
                name="<?php echo esc_attr("{$name}[client_secret]"); ?>"
                value=""
                placeholder="<?php echo $is_saved && $agent['client_secret'] !== '' ? esc_attr__('Saved. Leave blank to keep it.', 'nalu-ai') : ''; ?>" />
        </td>
    </tr>
    <?php
}

add_action('admin_enqueue_scripts', function ($hook_suffix) {
    if ($hook_suffix !== 'toplevel_page_' . NALU_AI_SETTINGS_PAGE) {
        return;
    }

    // Printed into the page rather than linked: some hosts' CDNs ignore the ?ver= query and keep
    // serving the previous version's files after an update, which leaves the new page unstyled.
    $assets = dirname(NALU_AI_FILE) . '/assets';

    wp_register_style('nalu-ai-admin', false, array(), NALU_AI_VERSION);
    wp_enqueue_style('nalu-ai-admin');
    wp_add_inline_style('nalu-ai-admin', (string) file_get_contents($assets . '/css/nalu-ai-admin.css'));

    wp_register_script('nalu-ai-admin', false, array(), NALU_AI_VERSION, true);
    wp_enqueue_script('nalu-ai-admin');
    wp_add_inline_script('nalu-ai-admin', (string) file_get_contents($assets . '/js/nalu-ai-admin.js'));
});

function nalu_ai_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = nalu_ai_get_stored_settings();
    $status = nalu_ai_setup_status();
    $site_origin = nalu_ai_get_site_origin();
    $result = get_transient(nalu_ai_action_result_key());

    if ($result !== false) {
        delete_transient(nalu_ai_action_result_key());
    }
    ?>
    <div class="wrap noevora">
        <header class="noevora-header">
            <img src="<?php echo esc_url(plugins_url('assets/img/noevora-icon.png', NALU_AI_FILE)); ?>" alt="" width="48" height="48" />
            <div>
                <h1><?php esc_html_e('Noevora', 'nalu-ai'); ?></h1>
                <p><?php esc_html_e('AI chat for your WordPress site', 'nalu-ai'); ?></p>
            </div>
            <span class="noevora-status noevora-status--<?php echo esc_attr($status['state']); ?>"><?php echo esc_html($status['label']); ?></span>
        </header>
        <?php // WordPress moves admin notices to just after this marker. ?>
        <hr class="wp-header-end" />

        <?php settings_errors(); ?>

        <?php if (is_array($result)) : ?>
            <div class="notice notice-<?php echo $result['ok'] ? 'success' : 'error'; ?> is-dismissible">
                <p>
                    <?php echo esc_html($result['message']); ?>
                    <?php if (!empty($result['link'])) : ?>
                        <a href="<?php echo esc_url($result['link']['url']); ?>"><?php echo esc_html($result['link']['label']); ?></a>
                    <?php endif; ?>
                </p>
                <?php if (!empty($result['details'])) : ?>
                    <p><code><?php echo nl2br(esc_html($result['details'])); ?></code></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="noevora-layout">
            <form method="post" action="options.php" class="noevora-main" data-nalu-ai-settings>
                <?php settings_fields('nalu_ai'); ?>

                <section class="noevora-card">
                    <label class="noevora-switch">
                        <span>
                            <strong><?php esc_html_e('Show the chatbot on the site', 'nalu-ai'); ?></strong>
                            <span class="description"><?php echo esc_html($status['hint']); ?></span>
                        </span>
                        <input type="checkbox" role="switch" name="<?php echo esc_attr(NALU_AI_SETTINGS_OPTION); ?>[enabled]" value="1" <?php checked($settings['enabled'], '1'); ?> />
                    </label>
                </section>

                <section class="noevora-card">
                    <h2><?php esc_html_e('Connection', 'nalu-ai'); ?></h2>
                    <p class="noevora-lead"><?php esc_html_e('In Noevora, open your agent, set its platform to WordPress, and copy these from its embed credentials.', 'nalu-ai'); ?></p>
                    <?php nalu_ai_render_field('base_url'); ?>
                    <?php nalu_ai_render_field('agent_slug'); ?>
                    <div class="noevora-columns">
                        <?php nalu_ai_render_field('client_id'); ?>
                        <?php nalu_ai_render_field('client_secret'); ?>
                    </div>
                    <details class="noevora-advanced" <?php echo $settings['server_base_url'] !== '' ? 'open' : ''; ?>>
                        <summary><?php esc_html_e('Advanced', 'nalu-ai'); ?></summary>
                        <?php nalu_ai_render_field('server_base_url'); ?>
                    </details>
                </section>

                <section class="noevora-card">
                    <h2><?php esc_html_e('Display', 'nalu-ai'); ?></h2>
                    <fieldset class="noevora-columns">
                        <legend><?php esc_html_e('Where the floating chat appears', 'nalu-ai'); ?></legend>
                        <?php foreach (array(
                            'auto' => array(__('Every page', 'nalu-ai'), __('Except pages that have a chatbot shortcode.', 'nalu-ai')),
                            'shortcode' => array(__('Only pages with the shortcode', 'nalu-ai'), __('You choose the pages by adding the shortcode.', 'nalu-ai')),
                        ) as $mode => $text) : ?>
                            <label class="noevora-choice">
                                <input type="radio" name="<?php echo esc_attr(NALU_AI_SETTINGS_OPTION); ?>[load_mode]" value="<?php echo esc_attr($mode); ?>" <?php checked($settings['load_mode'], $mode); ?> />
                                <span><strong><?php echo esc_html($text[0]); ?></strong><span class="description"><?php echo esc_html($text[1]); ?></span></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="noevora-columns">
                        <?php nalu_ai_render_field('width'); ?>
                        <?php nalu_ai_render_field('height'); ?>
                    </div>
                    <p class="description"><?php esc_html_e('Desktop size, e.g. 600px or 80vh. On phones the chat fills the screen.', 'nalu-ai'); ?></p>
                </section>

                <section class="noevora-card">
                    <h2><?php esc_html_e('More agents', 'nalu-ai'); ?></h2>
                    <p class="noevora-lead"><?php echo wp_kses(
                        __('Optional. Use a different agent on some pages with <code>agent="slug"</code> in the shortcode. Each needs its own credentials and this site in its Allowed Origins.', 'nalu-ai'),
                        array('code' => array())
                    ); ?></p>
                    <?php nalu_ai_render_extra_agents($settings['extra_agents']); ?>
                </section>

                <div class="noevora-save">
                    <?php submit_button(__('Save settings', 'nalu-ai'), 'primary', 'submit', false); ?>
                    <span data-nalu-ai-unsaved="<?php esc_attr_e('You have unsaved changes.', 'nalu-ai'); ?>" role="status"></span>
                </div>
            </form>

            <aside class="noevora-side">
                <section class="noevora-card">
                    <h2><?php esc_html_e('Test connection', 'nalu-ai'); ?></h2>
                    <p><?php esc_html_e('First add this site to the agent\'s Allowed Origins in Noevora:', 'nalu-ai'); ?></p>
                    <?php nalu_ai_render_copyable($site_origin !== '' ? $site_origin : __('Unavailable', 'nalu-ai')); ?>
                    <p class="description"><?php esc_html_e('The test uses your saved settings, so save any changes first.', 'nalu-ai'); ?></p>
                    <?php nalu_ai_render_action_form('nalu_ai_test_connection', __('Test connection', 'nalu-ai'), __('The test could not run. Reload the page and try again.', 'nalu-ai')); ?>
                </section>

                <section class="noevora-card">
                    <h2><?php esc_html_e('Shortcodes', 'nalu-ai'); ?></h2>
                    <p><?php esc_html_e('Floating chat on one page:', 'nalu-ai'); ?></p>
                    <?php nalu_ai_render_copyable('[noevora_chatbot]'); ?>
                    <p><?php esc_html_e('Chat inside the page content:', 'nalu-ai'); ?></p>
                    <?php nalu_ai_render_copyable('[noevora_chatbot mode="inline" height="640px"]'); ?>
                    <p class="description"><?php echo wp_kses(
                        __('Existing <code>[nalu_ai_chatbot]</code> shortcodes keep working.', 'nalu-ai'),
                        array('code' => array())
                    ); ?></p>
                </section>

                <?php if (current_user_can('update_plugins')) : ?>
                    <section class="noevora-card">
                        <h2><?php esc_html_e('Updates', 'nalu-ai'); ?></h2>
                        <p>
                            <?php
                            /* translators: %s: installed version */
                            echo esc_html(sprintf(__('Installed version: %s', 'nalu-ai'), NALU_AI_VERSION));
                            ?>
                        </p>
                        <?php nalu_ai_render_action_form('nalu_ai_check_updates', __('Check for updates', 'nalu-ai'), __('The check could not run. Reload the page and try again.', 'nalu-ai')); ?>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
    </div>
    <?php
}

/**
 * What the saved settings add up to. "On" means visitors get the chatbot script, not that
 * Noevora accepted the credentials; Test connection checks that.
 */
function nalu_ai_setup_status() {
    $settings = nalu_ai_get_settings();

    if (nalu_ai_is_ready($settings)) {
        return array('state' => 'on', 'label' => __('On', 'nalu-ai'), 'hint' => __('Visitors can see the chatbot.', 'nalu-ai'));
    }

    if (nalu_ai_is_ready(array('enabled' => '1') + $settings)) {
        return array('state' => 'off', 'label' => __('Off', 'nalu-ai'), 'hint' => __('Visitors do not see the chatbot.', 'nalu-ai'));
    }

    return array('state' => 'setup', 'label' => __('Setup needed', 'nalu-ai'), 'hint' => __('Fill in the connection details below first.', 'nalu-ai'));
}

/** Text with a Copy button, which the page script shows when the browser can copy. */
function nalu_ai_render_copyable($text) {
    ?>
    <div class="noevora-copy">
        <code><?php echo esc_html($text); ?></code>
        <button type="button" class="button button-small" data-nalu-ai-copy="<?php echo esc_attr($text); ?>" data-copied-label="<?php esc_attr_e('Copied', 'nalu-ai'); ?>" hidden><?php esc_html_e('Copy', 'nalu-ai'); ?></button>
    </div>
    <?php
}

/** A button that runs one of the actions registered with nalu_ai_register_action(). */
function nalu_ai_render_action_form($action, $label, $error_message) {
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
        data-nalu-ai-action
        data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-error-message="<?php echo esc_attr($error_message); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>" />
        <?php wp_nonce_field($action); ?>
        <?php submit_button($label, 'secondary', $action . '_submit', false); ?>
        <span class="spinner"></span>
        <div data-nalu-ai-action-result aria-live="polite"></div>
    </form>
    <?php
}

function nalu_ai_action_result_key() {
    return 'nalu_ai_action_result_' . get_current_user_id();
}

/**
 * Registers a settings page action. The page script runs it in place through admin-ajax.php;
 * without JavaScript the form posts to admin-post.php and the result shows as a notice after
 * the redirect.
 *
 * $run returns array('ok' => bool, 'message' => string, plus optional 'details' => string and
 * 'link' => array('url' => string, 'label' => string)).
 */
function nalu_ai_register_action($action, $capability, $run) {
    add_action('wp_ajax_' . $action, function () use ($action, $capability, $run) {
        if (!current_user_can($capability)) {
            wp_send_json(array('ok' => false, 'message' => __('You are not allowed to do this.', 'nalu-ai')), 403);
        }

        check_ajax_referer($action);

        wp_send_json(call_user_func($run));
    });

    add_action('admin_post_' . $action, function () use ($action, $capability, $run) {
        if (!current_user_can($capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'nalu-ai'), 403);
        }

        check_admin_referer($action);

        set_transient(nalu_ai_action_result_key(), call_user_func($run), MINUTE_IN_SECONDS);
        wp_safe_redirect(nalu_ai_settings_page_url());
        exit;
    });
}

nalu_ai_register_action('nalu_ai_test_connection', 'manage_options', 'nalu_ai_run_connection_test');
nalu_ai_register_action('nalu_ai_check_updates', 'update_plugins', 'nalu_ai_check_for_updates');

/**
 * Requests a widget token for the main agent and each agent under More agents, with the saved
 * settings. Returns array('ok' => bool, 'message' => string, 'details' => string optional).
 */
function nalu_ai_run_connection_test() {
    $settings = nalu_ai_get_settings();

    if (empty($settings['base_url']) || empty($settings['agent_slug']) || empty($settings['client_id']) || empty($settings['client_secret'])) {
        return array(
            'ok' => false,
            'message' => __('Fill in the Noevora URL, agent slug, client ID, and client secret, then save before testing.', 'nalu-ai'),
        );
    }

    // The main agent, then each agent under More agents, each with its own credentials.
    $agents = array($settings);

    foreach ((array) $settings['extra_agents'] as $extra) {
        $agents[] = array_merge($settings, $extra);
    }

    $failures = array();
    $details = array();

    foreach ($agents as $agent) {
        if ($agent['client_id'] === '' || $agent['client_secret'] === '') {
            $failures[] = $agent['agent_slug'];
            $details[] = sprintf('%s · client ID or secret missing', $agent['agent_slug']);
            continue;
        }

        $token = nalu_ai_request_widget_token($agent);

        if (is_wp_error($token)) {
            $data = $token->get_error_data();
            $failures[] = $agent['agent_slug'];
            $details[] = sprintf(
                '%s · %s · POST %s · status %s · siteOrigin %s',
                $agent['agent_slug'],
                $token->get_error_message(),
                isset($data['requestUrl']) ? $data['requestUrl'] : 'n/a',
                !empty($data['status']) ? $data['status'] : 'no response',
                isset($data['siteOrigin']) ? $data['siteOrigin'] : 'n/a'
            );
        } else {
            // A working connection should take effect immediately, not after a cached failure expires.
            delete_transient(nalu_ai_token_transient($agent));
        }
    }

    if ($failures) {
        return array(
            'ok' => false,
            /* translators: %s: comma-separated agent slugs */
            'message' => sprintf(__('Connection failed for: %s', 'nalu-ai'), implode(', ', $failures)),
            'details' => implode("\n", $details),
        );
    }

    return array(
        'ok' => true,
        'message' => $settings['enabled'] === '1'
            ? sprintf(
                /* translators: %d: number of agents */
                _n('Connected. Noevora issued a widget token for this site.', 'Connected. Noevora issued widget tokens for all %d agents.', count($agents), 'nalu-ai'),
                count($agents)
            )
            : __('Connected. Enable the chatbot to show it to visitors.', 'nalu-ai'),
    );
}
