<?php
/**
 * AutoSEO Scheduler
 * 
 * Handles scheduled tasks like automatic article syncing
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class AutoSEO_Scheduler {

    /**
     * Constructor
     */
    public function __construct() {
        // Schedule automatic sync if not already scheduled
        if (!wp_next_scheduled('autoseo_auto_sync')) {
            // Run every hour
            wp_schedule_event(time(), 'hourly', 'autoseo_auto_sync');
        }

        // Hook into the scheduled event
        add_action('autoseo_auto_sync', array($this, 'run_auto_sync'));
    }

    /**
     * Run automatic article sync
     * 
     * This is called by WordPress cron on a scheduled basis
     */
    public function run_auto_sync() {
        // Only run if API key is configured
        $api_key = get_option('autoseo_api_key', '');
        if (empty($api_key)) {
            $this->log_debug('Auto-sync skipped: No API key configured');
            return;
        }

        $this->log_debug('Starting automatic article sync');

        try {
            $api = new AutoSEO_API();
            $result = $api->sync_articles();

            if (is_wp_error($result)) {
                $this->log_debug('Auto-sync failed: ' . $result->get_error_message());
            } else {
                $this->log_debug('Auto-sync completed: ' . $result['synced_count'] . ' articles synced');
                
                // Log errors if any
                if (!empty($result['errors'])) {
                    foreach ($result['errors'] as $error) {
                        $this->log_debug('Sync error: ' . $error);
                    }
                }
                
                // Send completion webhook with error details for remote diagnosis
                $api->send_webhook('sync_completed', array(
                    'articles_count' => $result['synced_count'],
                    'errors_count' => count($result['errors']),
                    'errors' => array_slice($result['errors'], 0, 10), // Limit to first 10 errors to avoid payload size issues
                ));
            }
        } catch (Exception $e) {
            $this->log_debug('Auto-sync exception: ' . $e->getMessage());
        }
    }

    /**
     * Manually trigger sync (for testing or admin actions)
     * 
     * @param bool $force_resync Force resync all articles
     * @return array|WP_Error
     */
    public function trigger_manual_sync($force_resync = false) {
        $api = new AutoSEO_API();
        return $api->sync_articles($force_resync);
    }

    /**
     * Clear scheduled sync events
     */
    public function clear_scheduled_events() {
        wp_clear_scheduled_hook('autoseo_auto_sync');
        $this->log_debug('Scheduled sync events cleared');
    }

    /**
     * Get next scheduled sync time
     * 
     * @return string|null
     */
    public function get_next_sync_time() {
        $timestamp = wp_next_scheduled('autoseo_auto_sync');
        
        if (!$timestamp) {
            return null;
        }

        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
    }

    /**
     * Log debug message (only if debug mode is enabled)
     * 
     * @param string $message
     */
    private function log_debug($message) {
        $debug_mode = get_option('autoseo_debug_mode', '1');
        if ($debug_mode === '1') {
            error_log('[AutoSEO Scheduler] ' . $message);
        }
    }
}
