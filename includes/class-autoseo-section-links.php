<?php
/**
 * Point links to a post's own sections at its current permalink.
 *
 * WordPress-free so Laravel unit tests can load it. The caller passes the
 * permalink, the post's earlier slugs (WordPress keeps them in _wp_old_slug)
 * and the href value to write (esc_url() of the permalink in WordPress).
 *
 * Table of contents links are sent as "{article url}#section", because a bare
 * "#section" resolves against <base href="/"> on some themes and opens the
 * homepage. That URL goes stale when the post's URL changes later, for
 * example after a rewrite gives it a new title and slug (site 33755,
 * 2026-12-15). Posts edited in WordPress keep their body on re-sync, so the
 * fix happens at render time.
 *
 * A link is rewritten when it is absolute, on the post's host, has a
 * fragment, and either
 *  - its path is the post's path (also the old trailing-slash form), or
 *  - its path is the post's path with an earlier slug, or
 *  - it sits in the AutoSEO table of contents and its fragment is the id of
 *    an element in this post.
 * Links to other pages are left alone.
 */

if (class_exists('AutoSEO_Section_Links')) {
    return;
}

class AutoSEO_Section_Links {

    /**
     * @param string   $content    Post HTML.
     * @param string   $permalink  The post's permalink (no fragment).
     * @param string[] $old_slugs  Earlier slugs of the post.
     * @param string|null $href    The href value to write; defaults to the escaped permalink.
     */
    public static function rewrite($content, $permalink, array $old_slugs = array(), $href = null) {
        if (!is_string($content) || $content === '' || strpos($content, '#') === false) {
            return $content;
        }

        $target = self::parse($permalink);
        if ($target === null || $target['path'] === '') {
            // A post whose permalink is the site root: nothing to tell apart.
            return $content;
        }

        if ($href === null) {
            $href = htmlspecialchars($permalink, ENT_QUOTES, 'UTF-8');
        }

        $own_paths = array($target['path'] => true);
        foreach (self::old_paths($target['path'], $old_slugs) as $path) {
            $own_paths[$path] = true;
        }

        $ids = self::element_ids($content);

        $rewrite = function ($html, $in_toc) use ($permalink, $target, $own_paths, $ids, $href) {
            return preg_replace_callback(
                '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(https?:\/\/[^"\'#\s]+)#([^"\'\s]+)\2/i',
                function ($m) use ($permalink, $target, $own_paths, $ids, $href, $in_toc) {
                    $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($url === $permalink) {
                        return $m[0];
                    }

                    $parts = self::parse($url);
                    if ($parts === null || $parts['host'] !== $target['host']) {
                        return $m[0];
                    }

                    $own = isset($own_paths[$parts['path']]);
                    if (!$own && $in_toc) {
                        $fragment = rawurldecode(html_entity_decode($m[4], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $own = isset($ids[$fragment]);
                    }
                    if (!$own) {
                        return $m[0];
                    }

                    return $m[1] . $m[2] . $href . '#' . $m[4] . $m[2];
                },
                $html
            ) ?? $html;
        };

        // The table of contents first: there a link to a section of this
        // post counts even when its path is one we do not know.
        $content = preg_replace_callback(
            '~<(nav|div)\b[^>]*\bclass\s*=\s*(["\'])[^"\']*\btable-of-contents\b[^"\']*\2[^>]*>.*?</\1>~is',
            function ($m) use ($rewrite) {
                return $rewrite($m[0], true);
            },
            $content
        ) ?? $content;

        return $rewrite($content, false);
    }

    /**
     * @return array{host: string, path: string}|null
     */
    private static function parse($url) {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !empty($parts['query'])) {
            return null;
        }

        return array(
            'host' => preg_replace('/^www\./i', '', strtolower($parts['host'])),
            'path' => rtrim(isset($parts['path']) ? $parts['path'] : '', '/'),
        );
    }

    /**
     * The post's path with each earlier slug in place of the current one.
     *
     * @param string[] $old_slugs
     * @return string[]
     */
    private static function old_paths($path, array $old_slugs) {
        $cut = strrpos($path, '/');
        if ($cut === false) {
            return array();
        }

        $parent = substr($path, 0, $cut);
        $paths = array();
        foreach ($old_slugs as $slug) {
            $slug = trim((string) $slug, '/');
            if ($slug !== '' && strpos($slug, '/') === false) {
                $paths[] = $parent . '/' . $slug;
            }
        }

        return $paths;
    }

    /**
     * @return array<string, true>
     */
    private static function element_ids($content) {
        $ids = array();
        if (preg_match_all('/\bid\s*=\s*(["\'])([^"\']+)\1/i', $content, $m)) {
            foreach ($m[2] as $id) {
                $ids[html_entity_decode($id, ENT_QUOTES | ENT_HTML5, 'UTF-8')] = true;
            }
        }

        return $ids;
    }
}
