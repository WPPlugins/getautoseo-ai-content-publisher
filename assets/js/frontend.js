/**
 * AutoSEO WordPress Plugin - Frontend JavaScript
 * Version: 1.2.9
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        // Lazy load infographic images if needed
        $('.autoseo-infographic-container img').each(function() {
            const $img = $(this);
            if ($img.attr('data-src')) {
                $img.attr('src', $img.attr('data-src'));
                $img.removeAttr('data-src');
            }
        });

        // Add smooth scroll to anchor links within AutoSEO articles
        $('.autoseo-article a[href^="#"]').on('click', function(e) {
            const target = $(this.getAttribute('href'));
            if (target.length) {
                e.preventDefault();
                $('html, body').stop().animate({
                    scrollTop: target.offset().top - 100
                }, 500);
            }
        });
    });

})(jQuery);

