/**
 * FastLayer Instant Click / Speculative Pre-render Engine
 * Prefetches internal links on hover / pointerdown / touchstart for 0ms instant page loads.
 */
(function() {
    'use strict';

    if (window.fastlayerInstantClickInitialized) {
        return;
    }
    window.fastlayerInstantClickInitialized = true;

    // Check support for fetch / prefetch
    var supported = 'fetch' in window || (document.createElement('link').relList && document.createElement('link').relList.supports && document.createElement('link').relList.supports('prefetch'));
    if (!supported) {
        return;
    }

    // Do not prefetch if user has Save-Data or slow connection
    var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (connection) {
        if (connection.saveData === true) {
            return;
        }
        if (/2g/.test(connection.effectiveType)) {
            return;
        }
    }

    var prefetchedUrls = new Set();
    var hoverTimer = null;
    var HOVER_DELAY = 65; // ms delay before prefetching to avoid unnecessary hits during rapid scrolling
    var currentOrigin = window.location.origin;

    function isPrefetchable(anchor) {
        if (!anchor || !anchor.href) {
            return false;
        }

        // Must be HTTP / HTTPS
        if (!/^https?:/i.test(anchor.href)) {
            return false;
        }

        // Must be same origin
        if (anchor.origin !== currentOrigin) {
            return false;
        }

        // Don't prefetch current page anchor hashes
        var targetPath = anchor.pathname + anchor.search;
        var currentPath = window.location.pathname + window.location.search;
        if (targetPath === currentPath) {
            return false;
        }

        // Ignore admin, login, cart, checkout, logout links
        var path = anchor.pathname.toLowerCase();
        var ignorePatterns = [
            '/wp-admin',
            '/wp-login',
            '/cart',
            '/checkout',
            '/my-account',
            'action=logout',
            'add-to-cart=',
            'download_file=',
            '/feed',
            '.pdf',
            '.zip',
            '.rar',
            '.jpg',
            '.jpeg',
            '.png',
            '.gif',
            '.webp',
            '.svg'
        ];

        for (var i = 0; i < ignorePatterns.length; i++) {
            if (anchor.href.indexOf(ignorePatterns[i]) !== -1) {
                return false;
            }
        }

        // Ignore if marked with no-prefetch attribute or rel=nofollow
        if (anchor.hasAttribute('data-no-instant') || anchor.rel === 'nofollow' || anchor.target === '_blank') {
            return false;
        }

        return !prefetchedUrls.has(anchor.href);
    }

    function prefetchUrl(url) {
        if (prefetchedUrls.has(url)) {
            return;
        }
        prefetchedUrls.add(url);

        try {
            var link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = url;
            link.as = 'document';
            document.head.appendChild(link);
        } catch (e) {
            // Fallback to fetch if prefetch tag fails
            if ('fetch' in window) {
                fetch(url, { credentials: 'same-origin', priority: 'low' }).catch(function() {});
            }
        }
    }

    function onPointerOver(e) {
        var anchor = e.target && e.target.closest('a');
        if (!anchor || !isPrefetchable(anchor)) {
            return;
        }

        hoverTimer = setTimeout(function() {
            prefetchUrl(anchor.href);
        }, HOVER_DELAY);
    }

    function onPointerOut(e) {
        if (hoverTimer) {
            clearTimeout(hoverTimer);
            hoverTimer = null;
        }
    }

    function onTouchStart(e) {
        var anchor = e.target && e.target.closest('a');
        if (anchor && isPrefetchable(anchor)) {
            prefetchUrl(anchor.href);
        }
    }

    // Attach listeners with passive flag for high scrolling performance
    var listenerOptions = { passive: true };
    document.addEventListener('mouseover', onPointerOver, listenerOptions);
    document.addEventListener('mouseout', onPointerOut, listenerOptions);
    document.addEventListener('touchstart', onTouchStart, listenerOptions);

})();
