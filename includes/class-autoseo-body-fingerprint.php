<?php
/**
 * Fingerprints of the parts of a post body a reader sees.
 *
 * WordPress-free so Laravel tests can load it. The AutoSEO server computes
 * match() too (App\Support\WordPressBodyFingerprint), so it can send the
 * fingerprints of article versions it sent before. Keep the two in step:
 * a change to match() needs a new MATCH_VERSION here and on the server.
 */

if (class_exists('AutoSEO_Body_Fingerprint')) {
    return;
}

class AutoSEO_Body_Fingerprint {

    /**
     * Version of match(). The server sends it next to
     * previous_body_fingerprints; other versions are ignored.
     */
    const MATCH_VERSION = 1;

    /**
     * Text, headings, lists, emphasis, links, and images. Editor-only
     * changes (paragraph tags, whitespace, entity encoding, attribute order)
     * do not change it, so opening and saving a post in the classic editor
     * is not an edit. Stored as _autoseo_body_fingerprint after a write.
     *
     * @param string $html Post body
     * @return string
     */
    public static function make($html) {
        $html = (string) $html;
        $html = preg_replace('/<!-- autoseo-infographic -->.*?<!-- \/autoseo-infographic -->/s', '', $html) ?? $html;
        foreach (array('autoseo-infographic-container', 'author-box', 'article-disclaimer') as $class) {
            for ($guard = 0; $guard < 5; $guard++) {
                $fragment = self::find_div_fragment($html, $class);
                if ($fragment === '') {
                    break;
                }
                $html = str_replace($fragment, ' ', $html);
            }
        }

        $structure = array();
        if (preg_match_all('/<\s*(\/?)\s*(h[1-6]|ul|ol|li|blockquote|strong|b|em|i|u|a|img|table|tr|td|th)\b/i', $html, $tags, PREG_SET_ORDER)) {
            $aliases = array('b' => 'strong', 'i' => 'em');
            foreach ($tags as $tag) {
                $name = strtolower($tag[2]);
                $structure[] = $tag[1] . (isset($aliases[$name]) ? $aliases[$name] : $name);
            }
        }

        $decode = function ($value) {
            return trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };
        $hrefs = preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/is', $html, $href_matches)
            ? array_map($decode, $href_matches[2])
            : array();
        $sources = preg_match_all('/<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $html, $src_matches)
            ? array_map($decode, $src_matches[2])
            : array();

        $text = $decode(preg_replace('/<[^>]*>/', ' ', $html) ?? $html);
        $text = trim(preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $text) ?? $text);

        $data = array($text, $structure, $hrefs, $sources);
        $json = function_exists('wp_json_encode') ? wp_json_encode($data) : json_encode($data);

        return md5((string) $json);
    }

    /**
     * make() of a body with two differences left out, for a post AutoSEO
     * has no fingerprint for:
     *  - a link to one of the post's own sections counts as "#section",
     *    also when it is "{post url}#section". AutoSEO sends table of
     *    contents links with the full post URL since 2026-10-19; older
     *    posts hold "#section" or the URL of an earlier slug.
     *  - YouTube embeds, which the plugin rewrites on every write.
     *
     * @param string $html Post body
     * @return string
     */
    public static function match($html) {
        $html = (string) $html;
        if (stripos($html, 'youtube') !== false) {
            $html = preg_replace('/<div\b[^>]*class=["\'][^"\']*\byoutube-embed\b[^"\']*["\'][^>]*>.*?<\/div>/is', ' ', $html) ?? $html;
            $html = preg_replace('/<iframe\b[^>]*src=["\']https?:\/\/(?:www\.)?youtube(?:-nocookie)?\.com\/embed\/[a-zA-Z0-9_-]{11}[^"\']*["\'][^>]*>.*?<\/iframe>/is', ' ', $html) ?? $html;
        }

        return self::make(self::relative_section_links($html));
    }

    /**
     * Write "{any url}#section" as "#section" when an element of this body
     * has that id.
     *
     * @param string $html Post body
     * @return string
     */
    public static function relative_section_links($html) {
        if (strpos($html, '#') === false
            || !preg_match_all('/\bid\s*=\s*(["\'])([^"\']+)\1/i', $html, $id_matches)
        ) {
            return $html;
        }

        $ids = array();
        foreach ($id_matches[2] as $id) {
            $ids[html_entity_decode($id, ENT_QUOTES | ENT_HTML5, 'UTF-8')] = true;
        }

        return preg_replace_callback(
            '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])([^"\'#\s]+)#([^"\'\s]+)\2/i',
            function ($m) use ($ids) {
                $fragment = rawurldecode(html_entity_decode($m[4], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (!isset($ids[$fragment])) {
                    return $m[0];
                }

                return $m[1] . $m[2] . '#' . $m[4] . $m[2];
            },
            $html
        ) ?? $html;
    }

    /**
     * Return the exact HTML of the first div with class $class.
     *
     * @param string $html Source HTML
     * @param string $class Class name
     * @return string
     */
    public static function find_div_fragment($html, $class) {
        $pattern = '/<div\b(?=[^>]*\bclass\s*=\s*(["\'])(?:(?!\1).)*(?<![\w-])' . preg_quote($class, '/') . '(?![\w-])(?:(?!\1).)*\1)[^>]*>/is';
        if (!preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE)) {
            return '';
        }

        $start = $match[0][1];
        $end = self::find_matching_div_end($html, $start);
        if ($end === null) {
            return '';
        }

        return substr($html, $start, $end - $start);
    }

    /**
     * @param string $content HTML
     * @param int $start Offset of an opening div
     * @return int|null Offset just past its closing div
     */
    public static function find_matching_div_end($content, $start) {
        $fragment = substr($content, $start);
        if (!preg_match_all('/<\/?div\b[^>]*>/i', $fragment, $tags, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $depth = 0;
        foreach ($tags[0] as $tag) {
            $is_closing = strpos($tag[0], '</') === 0;
            $depth += $is_closing ? -1 : 1;

            if ($depth === 0) {
                return $start + $tag[1] + strlen($tag[0]);
            }
        }

        return null;
    }
}
