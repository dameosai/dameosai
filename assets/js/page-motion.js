(function () {
    'use strict';

    function initializeMotion() {
        var loader = document.querySelector('.site-loading-skeleton');
        if (loader) requestAnimationFrame(function () { loader.classList.add('site-loading-skeleton-hidden'); });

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
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeMotion, { once: true });
    else initializeMotion();
})();
