<?php
/**
 * AutoSEO Notifications
 * 
 * Handles notification system for sync status and cron detection
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class AutoSEO_Notifications {

    /**
     * Time threshold for sync warning (24 hours in seconds)
     */
    const SYNC_WARNING_THRESHOLD = 86400; // 24 hours

    /**
     * Constructor
     */
    public function __construct() {
        // Add admin notices
        add_action('admin_notices', array($this, 'display_notifications'));
        
        // Add AJAX handler for manual sync
        add_action('wp_ajax_autoseo_manual_sync', array($this, 'ajax_manual_sync'));
        
        // Add AJAX handler for dismissing notifications
        add_action('wp_ajax_autoseo_dismiss_notification', array($this, 'ajax_dismiss_notification'));
    }

    /**
     * Check if last sync was more than 24 hours ago
     * 
     * @return bool
     */
    public function needs_sync() {
        $last_sync = get_option('autoseo_last_sync_time');
        
        // If never synced, we need to sync
        if (empty($last_sync)) {
            return true;
        }

        // Convert last sync time to timestamp
        $last_sync_timestamp = strtotime($last_sync);
        $current_timestamp = current_time('timestamp');
        
        // Check if more than 24 hours have passed
        $time_difference = $current_timestamp - $last_sync_timestamp;
        
        return $time_difference > self::SYNC_WARNING_THRESHOLD;
    }

    /**
     * Get time since last sync in human-readable format
     * 
     * @return string|null
     */
    public function get_time_since_last_sync() {
        $last_sync = get_option('autoseo_last_sync_time');
        
        if (empty($last_sync)) {
            return null;
        }

        $last_sync_timestamp = strtotime($last_sync);
        return human_time_diff($last_sync_timestamp, current_time('timestamp'));
    }

    /**
     * Check if WordPress cron is working
     * 
     * @return bool
     */
    public function is_cron_working() {
        // Check if DISABLE_WP_CRON is defined and true
        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            return false;
        }

        // Check if our scheduled event exists
        $next_scheduled = wp_next_scheduled('autoseo_auto_sync');
        
        // If no scheduled event, cron might not be working
        if (!$next_scheduled) {
            return false;
        }

        // Check if there are any past-due scheduled events
        // This would indicate cron isn't running properly
        $crons = _get_cron_array();
        if (empty($crons)) {
            return true; // No crons = can't determine, assume it's okay
        }

        $current_time = current_time('timestamp');
        $overdue_count = 0;

        foreach ($crons as $timestamp => $cron) {
            if ($timestamp < ($current_time - 600)) { // More than 10 minutes overdue
                $overdue_count++;
            }
        }

        // If there are multiple overdue cron jobs, likely cron isn't running
        if ($overdue_count > 3) {
            return false;
        }

        return true;
    }

    /**
     * Display admin notifications
     */
    public function display_notifications() {
        // Only show on admin pages
        if (!is_admin()) {
            return;
        }

        // Don't show if API key is not configured
        $api_key = get_option('autoseo_api_key', '');
        if (empty($api_key)) {
            return;
        }

        $screen = get_current_screen();
        
        // Show on dashboard and AutoSEO plugin pages
        $show_on_pages = array(
            'dashboard',
            'toplevel_page_autoseo',
            'autoseo_page_autoseo-settings'
        );

        if (!in_array($screen->id, $show_on_pages, true)) {
            return;
        }

        // Check if notification was dismissed (expires after 1 hour)
        $dismissed_until = get_transient('autoseo_notification_dismissed');
        if ($dismissed_until) {
            return;
        }

        // Display sync warning notification
        if ($this->needs_sync()) {
            $this->display_sync_warning();
        }

        // Display cron warning notification
        if (!$this->is_cron_working()) {
            $this->display_cron_warning();
        }
    }

    /**
     * Display sync warning notification
     */
    private function display_sync_warning() {
        $time_since = $this->get_time_since_last_sync();
        $message = $time_since 
            /* translators: %s: human-readable time since last sync (e.g., "2 hours", "3 days") */
            ? sprintf(__('Your articles haven\'t synced in %s.', 'getautoseo-ai-content-publisher'), $time_since)
            : __('Your articles have never been synced.', 'getautoseo-ai-content-publisher');
        
        ?>
        <div class="notice notice-warning autoseo-sync-notice is-dismissible" data-notice-type="sync">
            <div class="autoseo-notification-content">
                <div class="autoseo-notification-icon">
                    <span class="dashicons dashicons-update-alt"></span>
                </div>
                <div class="autoseo-notification-message">
                    <p>
                        <strong><?php esc_html_e('AutoSEO Sync Needed', 'getautoseo-ai-content-publisher'); ?></strong><br>
                        <?php echo esc_html($message); ?>
                        <?php esc_html_e('Keep your content fresh—sync now to publish your latest articles.', 'getautoseo-ai-content-publisher'); ?>
                    </p>
                </div>
                <div class="autoseo-notification-actions">
                    <button type="button" class="button button-primary autoseo-sync-now-btn" data-syncing-text="<?php esc_attr_e('Syncing...', 'getautoseo-ai-content-publisher'); ?>">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Sync Now', 'getautoseo-ai-content-publisher'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Display cron warning notification
     */
    private function display_cron_warning() {
        ?>
        <div class="notice notice-error autoseo-cron-notice is-dismissible" data-notice-type="cron">
            <div class="autoseo-notification-content">
                <div class="autoseo-notification-icon">
                    <span class="dashicons dashicons-warning"></span>
                </div>
                <div class="autoseo-notification-message">
                    <p>
                        <strong><?php esc_html_e('WordPress Cron Not Running', 'getautoseo-ai-content-publisher'); ?></strong><br>
                        <?php esc_html_e('AutoSEO needs WordPress cron to automatically sync your articles. Your articles won\'t sync on schedule until this is fixed.', 'getautoseo-ai-content-publisher'); ?>
                    </p>
                    <p>
                        <strong><?php esc_html_e('How to fix:', 'getautoseo-ai-content-publisher'); ?></strong>
                    </p>
                    <ul style="margin-left: 20px; list-style: disc;">
                        <li><?php esc_html_e('Contact your hosting provider to enable WordPress cron', 'getautoseo-ai-content-publisher'); ?></li>
                        <li><?php esc_html_e('Or set up a server cron job to run wp-cron.php', 'getautoseo-ai-content-publisher'); ?></li>
                        <li>
                            <?php 
                            printf(
                                /* translators: %s: link to WordPress documentation */
                                esc_html__('Learn more: %s', 'getautoseo-ai-content-publisher'),
                                '<a href="https://developer.wordpress.org/plugins/cron/" target="_blank" rel="noopener noreferrer">' . esc_html__('WordPress Cron Documentation', 'getautoseo-ai-content-publisher') . '</a>'
                            ); 
                            ?>
                        </li>
                    </ul>
                    <p>
                        <em><?php esc_html_e('In the meantime, you can manually sync articles using the "Sync Now" button.', 'getautoseo-ai-content-publisher'); ?></em>
                    </p>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX handler for manual sync
     */
    public function ajax_manual_sync() {
        // Verify nonce
        check_ajax_referer('autoseo_ajax_nonce', 'nonce');

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'getautoseo-ai-content-publisher')
            ));
            return;
        }

        try {
            // Initialize API class and trigger sync
            $api = new AutoSEO_API();
            $result = $api->sync_articles();
            
            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }
            
            // Clear any dismissed notification transients
            delete_transient('autoseo_notification_dismissed');
            
            // Send completion webhook with error details for remote diagnosis
            $api->send_webhook('sync_completed', array(
                'articles_count' => $result['synced_count'],
                'errors_count' => count($result['errors']),
                'errors' => array_slice($result['errors'], 0, 10), // Limit to first 10 errors
                'trigger' => 'manual', // Indicate this was a manual sync
            ));
            
            wp_send_json_success(array(
                'message' => $result['message'],
                'synced_count' => $result['synced_count'],
                'errors' => $result['errors']
            ));
            
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Sync failed: ', 'getautoseo-ai-content-publisher') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for dismissing notifications
     */
    public function ajax_dismiss_notification() {
        // Verify nonce
        check_ajax_referer('autoseo_ajax_nonce', 'nonce');

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'getautoseo-ai-content-publisher')
            ));
            return;
        }

        // Set transient to hide notification for 1 hour
        set_transient('autoseo_notification_dismissed', time(), HOUR_IN_SECONDS);

        wp_send_json_success(array(
            'message' => __('Notification dismissed', 'getautoseo-ai-content-publisher')
        ));
    }
}

