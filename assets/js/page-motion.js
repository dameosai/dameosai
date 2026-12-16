(function () {
    'use strict';

    document.documentElement.classList.add('site-loading-skeleton-active');

    function showContentSkeletons() {
        document.querySelectorAll('[data-card-skeleton], [data-detail-skeleton]').forEach(function (skeleton) {
            skeleton.hidden = false;
        });
    }

    if (document.readyState === 'loading') showContentSkeletons();

    function initializeMotion() {
        var loader = document.querySelector('.site-loading-skeleton');
        document.documentElement.classList.remove('site-loading-skeleton-active');
        if (loader) loader.classList.add('site-loading-skeleton-hidden');

        if (window.AOS) {
            window.AOS.init({
                duration: 520,
                easing: 'ease-out-cubic',
                once: true,
                offset: 32,
                delay: 0,
                disable: function () { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
            });
            window.AOS.refreshHard();
        } else document.documentElement.classList.add('aos-unavailable');

        document.querySelectorAll('[data-card-skeleton]').forEach(function (skeleton) {
            var grid = skeleton.parentElement;
            var hasRenderedCards = grid && grid.querySelector('[data-id], article');
            if (hasRenderedCards) skeleton.remove();
            else skeleton.hidden = false;
        });

        document.querySelectorAll('[data-detail-skeleton]').forEach(function (skeleton) {
            var content = skeleton.parentElement;
            var hasContent = content && content.querySelector('article, form, #main-slide-img');
            skeleton.hidden = Boolean(hasContent);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeMotion, { once: true });
    else initializeMotion();
})();
