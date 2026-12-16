(function () {
    'use strict';

    var initialized = false;
    var fallbackTimer;

    function finishLoading() {
        var loader = document.querySelector('.site-loading-skeleton');
        if (loader) {
            loader.classList.add('site-loading-skeleton-hidden');
            window.setTimeout(function () { loader.remove(); }, 220);
        }
    }

    function revealAosTargets() {
        document.documentElement.classList.add('aos-unavailable');
        document.querySelectorAll('[data-aos]').forEach(function (element) {
            element.classList.add('aos-fallback-visible');
        });
    }

    function initializeMotion() {
        if (initialized) return;
        if (!window.AOS) return;
        initialized = true;
        window.clearTimeout(fallbackTimer);
        var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        try {
            window.AOS.init({
                duration: 560,
                easing: 'ease-out-cubic',
                once: true,
                offset: 40,
                delay: 0,
                disable: reducedMotion
            });
            window.AOS.refreshHard();
        } catch (error) {
            initialized = false;
            revealAosTargets();
        }
        document.documentElement.classList.add('aos-ready');
        finishLoading();
    }

    function onDomReady() {
        var codeVisual = document.querySelector('[data-code-typing]');
        if (codeVisual) {
            var codeLines = codeVisual.querySelectorAll('.home-code-line');
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                codeVisual.classList.add('is-typed');
            } else {
                window.setTimeout(function () {
                    codeVisual.classList.add('is-typing');
                    window.setTimeout(function () { codeVisual.classList.add('is-typed'); }, codeLines.length * 700 + 700);
                }, 350);
            }
        }

        document.querySelectorAll('main > section, main article, #main-content > section').forEach(function (element) {
            if (!element.hasAttribute('data-aos')) element.setAttribute('data-aos', 'fade-up');
        });

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            revealAosTargets();
            finishLoading();
            return;
        }

        initializeMotion();
        fallbackTimer = window.setTimeout(function () {
            if (!initialized) {
                revealAosTargets();
                finishLoading();
            }
        }, 1800);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onDomReady, { once: true });
    else onDomReady();

    window.addEventListener('load', initializeMotion, { once: true });
    window.addEventListener('pageshow', function () {
        if (window.AOS) {
            initializeMotion();
            window.AOS.refreshHard();
        }
    });

    window.addEventListener('resize', function () {
        if (window.AOS && initialized) window.AOS.refresh();
    }, { passive: true });
})();
