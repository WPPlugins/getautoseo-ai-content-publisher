<?php
/**
 * AutoSEO Publisher
 * 
 * Handles publishing of synced articles to WordPress
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class AutoSEO_Publisher {

    /**
     * Publish an article from the sync table to WordPress
     * 
     * @param int $article_table_id ID from wp_autoseo_articles table
     * @return array|WP_Error
     */
    public function publish_article($article_table_id) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'autoseo_articles';
        
        // Get article from sync table
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is safely constructed from $wpdb->prefix
        $article = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d",
            $article_table_id
        ));

        if (!$article) {
            return new WP_Error('article_not_found', __('Article not found in sync table', 'getautoseo-ai-content-publisher'));
        }

        // Check if article already published
        if ($article->post_id) {
            // Verify the post still exists
            $existing_post = get_post($article->post_id);
            if ($existing_post) {
                // Post exists - UPDATE it with the latest content
                $this->log_debug(sprintf(
                    'Article "%s" (ID: %d) already published - updating WordPress post (Post ID: %d)',
                    $article->title,
                    $article->autoseo_id,
                    $article->post_id
                ));
                
                return $this->update_existing_article($article_table_id, $article, $existing_post);
            }
        }

        // DUPLICATE PREVENTION: Check if a post with this exact title already exists
        // Using WP_Query instead of deprecated get_page_by_title()
        $title_query = new WP_Query(array(
            'post_type'              => 'post',
            'title'                  => $article->title,
            'post_status'            => 'all',
            'posts_per_page'         => 1,
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_term_cache' => false,
            'update_post_meta_cache' => false,
        ));
        $existing_post_by_title = !empty($title_query->posts) ? $title_query->posts[0] : null;
        wp_reset_postdata();
        
        if ($existing_post_by_title) {
            // A WordPress post with this exact title already exists
            // Link the existing post instead of creating a duplicate
            $wpdb->update(
                $table_name,
                array(
                    'post_id' => $existing_post_by_title->ID,
                    'status' => 'linked',
                ),
                array('id' => $article_table_id),
                array('%d', '%s'),
                array('%d')
            );

            $this->log_debug(sprintf(
                'Article "%s" linked to existing WordPress post (ID: %d) to prevent duplicate',
                $article->title,
                $existing_post_by_title->ID
            ));

            return array(
                'success' => true,
                'message' => __('Article linked to existing post (duplicate prevention)', 'getautoseo-ai-content-publisher'),
                'post_id' => $existing_post_by_title->ID,
                'action' => 'linked',
            );
        }

        // Get default settings
        $default_category = get_option('autoseo_post_category', 1);
        $default_author = get_option('autoseo_author_id', get_current_user_id());

        // Prepare post data
        $post_data = array(
            'post_title' => $article->title,
            'post_content' => $article->content,
            'post_excerpt' => $article->excerpt,
            'post_status' => 'publish',
            'post_author' => $default_author,
            'post_category' => array($default_category),
            'post_type' => 'post',
            'meta_input' => array(
                '_autoseo_article_id' => $article->autoseo_id,
                '_autoseo_managed' => '1',
            ),
        );

        // Handle hero image (preferred for featured image)
        $featured_image_id = null;
        $hero_image_url = null;
        if (!empty($article->hero_image_url)) {
            $hero_image_url = $article->hero_image_url;
            $featured_image_id = $this->download_and_attach_image(
                $article->hero_image_url,
                $article->title . ' - Hero Image'
            );
        } elseif (!empty($article->featured_image_url)) {
            // Fallback to featured_image_url if no hero image
            $hero_image_url = $article->featured_image_url;
            $featured_image_id = $this->download_and_attach_image(
                $article->featured_image_url,
                $article->title . ' - Featured Image'
            );
        }

        // Insert the post
        $post_id = wp_insert_post($post_data);

        if (is_wp_error($post_id)) {
            $this->log_debug('Failed to create WordPress post: ' . $post_id->get_error_message());
            return $post_id;
        }

        // Set featured image if we have one
        if ($featured_image_id) {
            set_post_thumbnail($post_id, $featured_image_id);
            // Store the URL so we can detect changes in future syncs
            if ($hero_image_url) {
                update_post_meta($post_id, '_autoseo_hero_image_url', $hero_image_url);
            }
        }

        // Handle infographic image (download and attach to post)
        if (!empty($article->infographic_image_url)) {
            $infographic_image_id = $this->download_and_attach_image(
                $article->infographic_image_url,
                $article->title . ' - Infographic',
                $post_id
            );
            
            if ($infographic_image_id) {
                update_post_meta($post_id, '_autoseo_infographic_image_id', $infographic_image_id);
                // Store the URL so we can detect changes in future syncs
                update_post_meta($post_id, '_autoseo_infographic_image_url', $article->infographic_image_url);
            }
        }

        // Store infographic HTML as post meta
        if (!empty($article->infographic_html)) {
            update_post_meta($post_id, '_autoseo_infographic_html', $article->infographic_html);
        }

        // Store keywords as post meta
        if (!empty($article->keywords)) {
            $keywords_array = explode(',', $article->keywords);
            $keywords_array = array_map('trim', $keywords_array);
            update_post_meta($post_id, '_autoseo_keywords', $keywords_array);
        }

        // Update sync table with post_id and published status
        $wpdb->update(
            $table_name,
            array(
                'post_id' => $post_id,
                'status' => 'published',
                'published_at' => current_time('mysql'),
            ),
            array('id' => $article_table_id),
            array('%d', '%s', '%s'),
            array('%d')
        );

        // Get the published URL
        $published_url = get_permalink($post_id);

        // Send webhook to AutoSEO API
        $api = new AutoSEO_API();
        $api->send_webhook('article_published', array(
            'article_id' => $article->autoseo_id,
            'wordpress_post_id' => $post_id,
            'published_url' => $published_url,
        ));

        $this->log_debug(sprintf(
            'Article "%s" published successfully (Post ID: %d, URL: %s)',
            $article->title,
            $post_id,
            $published_url
        ));

        return array(
            'success' => true,
            'message' => __('Article published successfully', 'getautoseo-ai-content-publisher'),
            'post_id' => $post_id,
            'published_url' => $published_url,
        );
    }

    /**
     * Download and attach an image from URL
     * 
     * @param string $image_url URL of the image
     * @param string $title Title for the attachment
     * @param int|null $post_id Post ID to attach to (optional)
     * @return int|false Attachment ID or false on failure
     */
    private function download_and_attach_image($image_url, $title = '', $post_id = null) {
        if (empty($image_url)) {
            return false;
        }

        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');

        // Download the image
        $tmp_file = download_url($image_url);

        if (is_wp_error($tmp_file)) {
            $this->log_debug('Failed to download image: ' . $tmp_file->get_error_message());
            return false;
        }

        // Get file extension from URL
        $file_ext = pathinfo(wp_parse_url($image_url, PHP_URL_PATH), PATHINFO_EXTENSION);
        if (empty($file_ext)) {
            $file_ext = 'jpg'; // Default to jpg
        }

        // Prepare file array
        $file_array = array(
            'name' => sanitize_file_name($title . '.' . $file_ext),
            'tmp_name' => $tmp_file,
        );

        // Check for download errors
        if (!file_exists($file_array['tmp_name'])) {
            wp_delete_file($file_array['tmp_name']);
            $this->log_debug('Downloaded image file does not exist');
            return false;
        }

        // Upload the image to WordPress media library
        $attachment_id = media_handle_sideload($file_array, $post_id, $title);

        // Check for handle sideload errors
        if (is_wp_error($attachment_id)) {
            wp_delete_file($file_array['tmp_name']);
            $this->log_debug('Failed to sideload image: ' . $attachment_id->get_error_message());
            return false;
        }

        return $attachment_id;
    }

    /**
     * Update an existing WordPress post with new article content
     * 
     * @param int $article_table_id ID from wp_autoseo_articles table
     * @param object $article Article data from sync table
     * @param WP_Post $existing_post Existing WordPress post
     * @return array|WP_Error
     */
    private function update_existing_article($article_table_id, $article, $existing_post) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'autoseo_articles';
        
        // Get default settings
        $default_category = get_option('autoseo_post_category', 1);
        $default_author = get_option('autoseo_author_id', get_current_user_id());

        // Update the post content
        $post_data = array(
            'ID' => $existing_post->ID,
            'post_title' => $article->title,
            'post_content' => $article->content,
            'post_excerpt' => $article->excerpt,
            'post_author' => $default_author,
            'post_category' => array($default_category),
            'meta_input' => array(
                '_autoseo_article_id' => $article->autoseo_id,
                '_autoseo_managed' => '1',
            ),
        );

        $result = wp_update_post($post_data, true);

        if (is_wp_error($result)) {
            $this->log_debug('Failed to update WordPress post: ' . $result->get_error_message());
            return $result;
        }

        // Handle hero/featured image - ONLY download if URL has ACTUALLY changed
        $current_hero_url = get_post_meta($existing_post->ID, '_autoseo_hero_image_url', true);
        $new_hero_url = !empty($article->hero_image_url) ? $article->hero_image_url : $article->featured_image_url;
        $has_featured_image = has_post_thumbnail($existing_post->ID);
        
        // Determine if we should download the hero image
        // IMPORTANT: For posts created before v1.3.5, the meta won't exist
        // In that case, if thumbnail already exists, DON'T download - just store the URL
        $should_download_hero = false;
        
        if (!empty($new_hero_url)) {
            if (!$has_featured_image) {
                // No featured image exists - need to download
                $should_download_hero = true;
                $this->log_debug(sprintf(
                    'Hero image download needed for post %d - no featured image exists',
                    $existing_post->ID
                ));
            } elseif (!empty($current_hero_url) && $new_hero_url !== $current_hero_url) {
                // URL has changed from a KNOWN previous value - re-download
                $should_download_hero = true;
                $this->log_debug(sprintf(
                    'Hero image download needed for post %d - URL changed from "%s" to "%s"',
                    $existing_post->ID,
                    $current_hero_url,
                    $new_hero_url
                ));
            } elseif (empty($current_hero_url) && $has_featured_image) {
                // Featured image exists but meta doesn't (pre-v1.3.5 post)
                // DON'T download, just store the URL so we can track future changes
                update_post_meta($existing_post->ID, '_autoseo_hero_image_url', $new_hero_url);
                $this->log_debug(sprintf(
                    'Skipping hero image download for post %d - thumbnail exists (pre-v1.3.5 post), storing URL for future tracking',
                    $existing_post->ID
                ));
            } else {
                $this->log_debug(sprintf(
                    'Skipping hero image download for post %d - URL unchanged ("%s")',
                    $existing_post->ID,
                    $new_hero_url
                ));
            }
        }
        
        if ($should_download_hero) {
            $featured_image_id = $this->download_and_attach_image(
                $new_hero_url,
                $article->title . ' - Hero Image'
            );
            
            if ($featured_image_id) {
                set_post_thumbnail($existing_post->ID, $featured_image_id);
                // Store the URL so we can detect changes in future syncs
                update_post_meta($existing_post->ID, '_autoseo_hero_image_url', $new_hero_url);
            }
        }

        // Handle infographic image - ONLY download if URL has ACTUALLY changed
        $current_infographic_url = get_post_meta($existing_post->ID, '_autoseo_infographic_image_url', true);
        $current_infographic_id = get_post_meta($existing_post->ID, '_autoseo_infographic_image_id', true);
        
        // Determine if we should download the infographic
        $should_download_infographic = false;
        
        if (!empty($article->infographic_image_url)) {
            if (empty($current_infographic_id)) {
                // No infographic exists yet - download it
                $should_download_infographic = true;
                $this->log_debug(sprintf(
                    'Infographic download needed for post %d - no infographic exists',
                    $existing_post->ID
                ));
            } elseif (!empty($current_infographic_url) && $article->infographic_image_url !== $current_infographic_url) {
                // URL has changed from a KNOWN previous value - re-download
                $should_download_infographic = true;
                $this->log_debug(sprintf(
                    'Infographic download needed for post %d - URL changed',
                    $existing_post->ID
                ));
            } elseif (empty($current_infographic_url) && !empty($current_infographic_id)) {
                // Infographic exists but URL meta doesn't (pre-v1.3.5 post)
                // DON'T download, just store the URL
                update_post_meta($existing_post->ID, '_autoseo_infographic_image_url', $article->infographic_image_url);
                $this->log_debug(sprintf(
                    'Skipping infographic download for post %d - infographic exists (pre-v1.3.5 post), storing URL for future tracking',
                    $existing_post->ID
                ));
            } else {
                $this->log_debug(sprintf(
                    'Skipping infographic download for post %d - URL unchanged',
                    $existing_post->ID
                ));
            }
        }
        
        if ($should_download_infographic) {
            $infographic_image_id = $this->download_and_attach_image(
                $article->infographic_image_url,
                $article->title . ' - Infographic',
                $existing_post->ID
            );
            
            if ($infographic_image_id) {
                update_post_meta($existing_post->ID, '_autoseo_infographic_image_id', $infographic_image_id);
                update_post_meta($existing_post->ID, '_autoseo_infographic_image_url', $article->infographic_image_url);
            }
        }

        // Update infographic HTML
        if (!empty($article->infographic_html)) {
            update_post_meta($existing_post->ID, '_autoseo_infographic_html', $article->infographic_html);
        }

        // Update keywords
        if (!empty($article->keywords)) {
            $keywords_array = explode(',', $article->keywords);
            $keywords_array = array_map('trim', $keywords_array);
            update_post_meta($existing_post->ID, '_autoseo_keywords', $keywords_array);
        }

        // Update sync table
        $wpdb->update(
            $table_name,
            array(
                'status' => 'published',
                'published_at' => current_time('mysql'),
            ),
            array('id' => $article_table_id),
            array('%s', '%s'),
            array('%d')
        );

        $published_url = get_permalink($existing_post->ID);

        // Send webhook to AutoSEO API (also on updates!)
        $api = new AutoSEO_API();
        $api->send_webhook('article_published', array(
            'article_id' => $article->autoseo_id,
            'wordpress_post_id' => $existing_post->ID,
            'published_url' => $published_url,
        ));

        $this->log_debug(sprintf(
            'Article "%s" updated successfully (Post ID: %d, URL: %s)',
            $article->title,
            $existing_post->ID,
            $published_url
        ));

        return array(
            'success' => true,
            'message' => __('Article updated successfully', 'getautoseo-ai-content-publisher'),
            'post_id' => $existing_post->ID,
            'published_url' => $published_url,
            'action' => 'updated',
        );
    }

    /**
     * Publish all pending articles
     * 
     * @param int $limit Maximum number of articles to publish (default: 10)
     * @return array
     */
    public function publish_pending_articles($limit = 10) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'autoseo_articles';
        
        // Get pending articles
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is safely constructed from $wpdb->prefix
        $pending_articles = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE status = %s ORDER BY synced_at ASC LIMIT %d",
            'pending',
            $limit
        ));

        $published_count = 0;
        $errors = array();

        foreach ($pending_articles as $article) {
            $result = $this->publish_article($article->id);
            
            if (!is_wp_error($result)) {
                $published_count++;
            } else {
                $errors[] = sprintf(
                    /* translators: 1: article title, 2: error message */
                    __('Failed to publish "%1$s": %2$s', 'getautoseo-ai-content-publisher'),
                    $article->title,
                    $result->get_error_message()
                );
            }
        }

        return array(
            'success' => true,
            'published_count' => $published_count,
            'errors' => $errors,
        );
    }

    /**
     * Log debug message (only if debug mode is enabled)
     * 
     * @param string $message
     */
    private function log_debug($message) {
        $debug_mode = get_option('autoseo_debug_mode', '1');
        if ($debug_mode === '1') {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging controlled by admin setting
            error_log('[AutoSEO Publisher] ' . $message);
        }
    }
}


