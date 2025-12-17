<?php
/**
 * AutoSEO Admin Settings Template
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Tab navigation doesn't require nonce verification
$autoseo_active_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'api';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
?>

<div class="wrap" id="autoseo-settings">
    <h1><?php esc_html_e('AutoSEO Settings', 'getautoseo-ai-content-publisher'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <a href="?page=autoseo-settings&tab=api" class="nav-tab <?php echo $autoseo_active_tab === 'api' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('API Configuration', 'getautoseo-ai-content-publisher'); ?>
        </a>
        <a href="?page=autoseo-settings&tab=publishing" class="nav-tab <?php echo $autoseo_active_tab === 'publishing' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('Publishing Settings', 'getautoseo-ai-content-publisher'); ?>
        </a>
        <a href="?page=autoseo-settings&tab=advanced" class="nav-tab <?php echo $autoseo_active_tab === 'advanced' ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e('Advanced', 'getautoseo-ai-content-publisher'); ?>
        </a>
    </h2>

    <div class="autoseo-settings-content">
        <?php if ($autoseo_active_tab === 'api'): ?>
            <!-- API Configuration Tab -->
            <form method="post" action="options.php">
                <?php settings_fields('autoseo_settings'); ?>
                <?php do_settings_sections('autoseo_api_settings'); ?>
                
                <!-- Hidden fields to preserve other settings when saving API settings -->
                <input type="hidden" name="autoseo_post_category" value="<?php echo esc_attr(get_option('autoseo_post_category', '1')); ?>" />
                <input type="hidden" name="autoseo_author_id" value="<?php echo esc_attr(get_option('autoseo_author_id', get_current_user_id())); ?>" />
                <input type="hidden" name="autoseo_debug_mode" value="<?php echo esc_attr(get_option('autoseo_debug_mode', '1')); ?>" />

                <table class="form-table">
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e('API Key', 'getautoseo-ai-content-publisher'); ?></th>
                        <td>
                            <input type="text"
                                   name="autoseo_api_key"
                                   value="<?php echo esc_attr(get_option('autoseo_api_key')); ?>"
                                   class="regular-text"
                                   placeholder="<?php esc_html_e('Your AutoSEO API Key', 'getautoseo-ai-content-publisher'); ?>" />
                            <p class="description">
                                <?php esc_html_e('Get your API key from your AutoSEO dashboard.', 'getautoseo-ai-content-publisher'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <div class="autoseo-connection-test">
                    <button type="button" id="test-api-connection" class="button button-secondary">
                        <?php esc_html_e('Test API Connection', 'getautoseo-ai-content-publisher'); ?>
                    </button>
                    <span id="connection-status"></span>
                </div>

                <?php submit_button(__('Save API Settings', 'getautoseo-ai-content-publisher')); ?>
            </form>

        <?php elseif ($autoseo_active_tab === 'publishing'): ?>
            <!-- Publishing Settings Tab -->
            <form method="post" action="options.php">
                <?php settings_fields('autoseo_settings'); ?>
                <?php do_settings_sections('autoseo_publishing_settings'); ?>
                
                <!-- Hidden field to preserve API key when saving publishing settings -->
                <input type="hidden" name="autoseo_api_key" value="<?php echo esc_attr(get_option('autoseo_api_key')); ?>" />
                <input type="hidden" name="autoseo_debug_mode" value="<?php echo esc_attr(get_option('autoseo_debug_mode', '1')); ?>" />

                <table class="form-table">
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e('Default Category', 'getautoseo-ai-content-publisher'); ?></th>
                        <td>
                            <?php wp_dropdown_categories(array(
                                'name' => 'autoseo_post_category',
                                'selected' => get_option('autoseo_post_category', '1'),
                                'hide_empty' => false,
                                'show_option_none' => __('Select Category', 'getautoseo-ai-content-publisher'),
                            )); ?>
                            <p class="description">
                                <?php esc_html_e('Default category for AutoSEO articles.', 'getautoseo-ai-content-publisher'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e('Default Author', 'getautoseo-ai-content-publisher'); ?></th>
                        <td>
                            <?php wp_dropdown_users(array(
                                'name' => 'autoseo_author_id',
                                'selected' => get_option('autoseo_author_id', get_current_user_id()),
                                'show_option_none' => __('Select Author', 'getautoseo-ai-content-publisher'),
                            )); ?>
                            <p class="description">
                                <?php esc_html_e('Default author for AutoSEO articles.', 'getautoseo-ai-content-publisher'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Publishing Settings', 'getautoseo-ai-content-publisher')); ?>
            </form>

        <?php elseif ($autoseo_active_tab === 'advanced'): ?>
            <!-- Advanced Settings Tab -->
            <div class="autoseo-advanced-settings">
                <h3><?php esc_html_e('Advanced Configuration', 'getautoseo-ai-content-publisher'); ?></h3>

                <div class="autoseo-info-box">
                    <h4><?php esc_html_e('System Information', 'getautoseo-ai-content-publisher'); ?></h4>
                    <table class="widefat">
                        <tr>
                            <td><strong><?php esc_html_e('Plugin Version', 'getautoseo-ai-content-publisher'); ?></strong></td>
                            <td><?php echo esc_html(AUTOSEO_VERSION); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php esc_html_e('WordPress Version', 'getautoseo-ai-content-publisher'); ?></strong></td>
                            <td><?php echo esc_html(get_bloginfo('version')); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php esc_html_e('PHP Version', 'getautoseo-ai-content-publisher'); ?></strong></td>
                            <td><?php echo esc_html(PHP_VERSION); ?></td>
                        </tr>
                    </table>
                </div>


                <div class="autoseo-info-box">
                    <h4><?php esc_html_e('Maintenance Actions', 'getautoseo-ai-content-publisher'); ?></h4>
                    <p><?php esc_html_e('Use these actions carefully as they cannot be undone.', 'getautoseo-ai-content-publisher'); ?></p>

                    <div class="autoseo-actions">
                        <button type="button" id="reset-settings" class="button button-secondary">
                            <?php esc_html_e('Reset All Settings', 'getautoseo-ai-content-publisher'); ?>
                        </button>
                    </div>
                </div>

                <div class="autoseo-info-box">
                    <h4><?php esc_html_e('Debug Information', 'getautoseo-ai-content-publisher'); ?></h4>
                    <p><?php esc_html_e('Enable debugging to help troubleshoot issues.', 'getautoseo-ai-content-publisher'); ?></p>

                    <label>
                        <input type="checkbox"
                               id="enable-debugging"
                               <?php checked(get_option('autoseo_debug_mode'), '1'); ?> />
                        <?php esc_html_e('Enable debug logging', 'getautoseo-ai-content-publisher'); ?>
                    </label>

                    <div class="autoseo-debug-info" style="margin-top: 10px;">
                        <p><strong><?php esc_html_e('Log File Location:', 'getautoseo-ai-content-publisher'); ?></strong></p>
                        <code><?php echo esc_html(WP_CONTENT_DIR . '/debug.log'); ?></code>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
// Enqueue inline styles for settings page
$autoseo_settings_inline_css = '
.autoseo-settings-content {
    margin-top: 20px;
}

.nav-tab-wrapper {
    border-bottom: 1px solid #ccc;
    margin-bottom: 30px;
}

.nav-tab {
    background: #f1f1f1;
    border: 1px solid #ccc;
    border-bottom: none;
    color: #555;
    text-decoration: none;
    padding: 10px 20px;
    margin-right: 4px;
    font-weight: 500;
    transition: all 0.2s ease;
}

.nav-tab:hover {
    background: #fff;
}

.nav-tab-active {
    background: #fff;
    color: #667eea;
    border-bottom: 1px solid #fff;
    border-top: 2px solid #667eea;
}

.autoseo-settings-card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    overflow: hidden;
    margin-bottom: 30px;
}

.autoseo-settings-card-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 30px;
    display: flex;
    align-items: center;
    gap: 20px;
}

.autoseo-settings-icon {
    width: 64px;
    height: 64px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
}

.autoseo-settings-card-header h2 {
    margin: 0;
    color: white;
    font-size: 1.8em;
}

.autoseo-settings-card-header p {
    margin: 5px 0 0 0;
    opacity: 0.9;
    font-size: 1em;
}

.autoseo-settings-form {
    padding: 30px;
}

.autoseo-form-field {
    margin-bottom: 30px;
}

.autoseo-form-field label {
    display: block;
    margin-bottom: 8px;
}

.autoseo-label-text {
    font-weight: 600;
    font-size: 15px;
    color: #1d2327;
}

.autoseo-label-required {
    color: #dc3545;
    margin-left: 4px;
}

.autoseo-input-wrapper {
    position: relative;
    display: flex;
    align-items: center;
}

.autoseo-input-icon {
    position: absolute;
    left: 15px;
    color: #667eea;
    font-size: 18px;
    pointer-events: none;
}

.autoseo-input,
.autoseo-select {
    width: 100%;
    padding: 14px 14px 14px 45px;
    border: 2px solid #e8eaed;
    border-radius: 8px;
    font-size: 15px;
    transition: all 0.2s ease;
    background: #fff;
}

.autoseo-input:focus,
.autoseo-select:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.autoseo-field-description {
    margin: 8px 0 0 0;
    color: #646970;
    font-size: 14px;
    line-height: 1.5;
}

.autoseo-field-description a {
    color: #667eea;
    text-decoration: none;
    font-weight: 500;
}

.autoseo-field-description a:hover {
    text-decoration: underline;
}

.autoseo-connection-test {
    margin: 30px 0;
    padding: 20px;
    background: #f8f9fe;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.autoseo-test-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    border: 2px solid #667eea;
    background: white;
    color: #667eea;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.autoseo-test-button:hover {
    background: #667eea;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.autoseo-test-button .dashicons {
    font-size: 18px;
}

.autoseo-connection-status {
    font-size: 14px;
    font-weight: 500;
}

.autoseo-form-actions {
    padding-top: 20px;
    border-top: 1px solid #e8eaed;
}

.autoseo-submit-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 14px 32px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
}

.autoseo-submit-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(102, 126, 234, 0.4);
}

.autoseo-submit-button .dashicons {
    font-size: 18px;
}

.autoseo-help-section {
    padding: 30px;
    background: #f8f9fa;
    border-top: 1px solid #e8eaed;
}

.autoseo-help-section h3 {
    margin: 0 0 20px 0;
    color: #1d2327;
    font-size: 1.3em;
}

.autoseo-help-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.autoseo-help-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 20px;
    background: white;
    border: 2px solid #e8eaed;
    border-radius: 8px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-align: center;
}

.autoseo-help-card:hover {
    border-color: #667eea;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.15);
}

.autoseo-help-card .dashicons {
    font-size: 32px;
    color: #667eea;
}

.autoseo-help-card strong {
    color: #1d2327;
    font-size: 15px;
}

.autoseo-help-card span:not(.dashicons) {
    color: #646970;
    font-size: 13px;
}

.autoseo-info-boxes {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}

.autoseo-info-box-small {
    display: flex;
    gap: 15px;
    padding: 20px;
    background: white;
    border: 2px solid #e8eaed;
    border-radius: 8px;
}

.autoseo-info-box-small .dashicons {
    font-size: 24px;
    color: #667eea;
    flex-shrink: 0;
    margin-top: 2px;
}

.autoseo-info-box-small strong {
    display: block;
    margin-bottom: 8px;
    color: #1d2327;
    font-size: 15px;
}

.autoseo-info-box-small p {
    margin: 0;
    color: #646970;
    font-size: 14px;
    line-height: 1.5;
}

.form-table th {
    width: 200px;
}

.autoseo-info-box {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
}

.autoseo-info-box h4 {
    margin: 0 0 15px 0;
    color: #1d2327;
}

.autoseo-info-box table {
    border: none;
    margin: 0;
}

.autoseo-info-box table tr {
    border-bottom: 1px solid #f0f0f0;
}

.autoseo-info-box table td {
    padding: 8px 0;
    border: none;
}

.autoseo-info-box table td:first-child {
    font-weight: 600;
    width: 200px;
}

.autoseo-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.autoseo-debug-info {
    background: #f8f9fa;
    padding: 10px;
    border-radius: 4px;
    margin-top: 10px;
}

.autoseo-debug-info code {
    background: #e9ecef;
    padding: 2px 4px;
    border-radius: 3px;
    font-family: monospace;
}

@media (max-width: 768px) {
    .autoseo-settings-card-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 20px;
    }
    
    .autoseo-settings-form {
        padding: 20px;
    }
    
    .autoseo-connection-test {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .autoseo-help-grid {
        grid-template-columns: 1fr;
    }
}
';
wp_add_inline_style('getautoseo-admin', $autoseo_settings_inline_css);
?>
