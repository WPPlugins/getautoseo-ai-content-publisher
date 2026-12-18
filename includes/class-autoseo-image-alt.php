<?php
/**
 * Decide whether AutoSEO may change the alt text of an image it attached.
 *
 * WordPress-free so Laravel unit tests can load it. Callers read the
 * attachment meta and pass plain strings, already run through
 * sanitize_text_field().
 *
 * A feedback rewrite that changed an article title left the old title as the
 * alt of the hero and the infographic on WordPress (site 33755, 2026-12-11).
 * An alt the customer wrote in WordPress must still stay.
 */

if (class_exists('AutoSEO_Image_Alt')) {
    return;
}

class AutoSEO_Image_Alt {

    /** Attachment meta: the alt AutoSEO last wrote (plugin 1.3.129 and later). */
    const META_KEY = '_autoseo_image_alt';

    /**
     * @param string        $current      The attachment's alt now
     * @param string        $ours         The alt AutoSEO last wrote, '' when not recorded
     * @param array<string> $known_titles Titles AutoSEO may have used as alt (old and current
     *                                    post title, the title the attachment was created with)
     * @return bool True when AutoSEO may replace $current
     */
    public static function is_replaceable($current, $ours, array $known_titles) {
        $current = (string) $current;
        $ours = (string) $ours;

        if ($current === '') {
            return true;
        }

        // Recorded: anything else was written in WordPress.
        if ($ours !== '') {
            return $current === $ours;
        }

        // Attached before the record existed: AutoSEO only ever wrote a title.
        foreach ($known_titles as $title) {
            $title = (string) $title;
            if ($title !== '' && $current === $title) {
                return true;
            }
        }

        return false;
    }

    /**
     * The article title in an attachment title AutoSEO created
     * ("<title> - Hero Image", "<title> - Infographic").
     *
     * @param string $attachment_title
     * @return string
     */
    public static function title_from_attachment_title($attachment_title) {
        return (string) preg_replace('/ - (Hero Image|Infographic)$/', '', (string) $attachment_title);
    }
}
