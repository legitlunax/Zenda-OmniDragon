'use strict';
(() => {
    const ticker = document.querySelector('[data-ranking-ticker]');
    if (!ticker) return;
    const track = ticker.querySelector('.ranking-ticker-track');
    const group = ticker.querySelector('.ranking-ticker-group');
    const viewport = ticker.querySelector('.ranking-ticker-viewport');
    const storageKey = `ranking-ticker-offset:${window.baseUrl || '/'}`;
    const playbackKey = `ranking-ticker-playback:${window.baseUrl || '/'}`;
    const toggle = document.querySelector('[data-ranking-ticker-toggle]');
    let paused = false;
    let pausedPhase = 0;
    try {
        const saved = JSON.parse(window.localStorage.getItem(playbackKey));
        if (saved && typeof saved.paused === 'boolean' && Number.isFinite(saved.phase) && saved.phase >= 0 && saved.phase < 1) {
            paused = saved.paused;
            pausedPhase = saved.phase;
        }
    } catch (error) { /* Preferences are optional if browser storage is blocked. */ }
    let offset = 0;
    try {
        const saved = Number(window.sessionStorage.getItem(storageKey));
        if (Number.isFinite(saved) && saved >= 0 && saved <= 86400000) offset = saved;
    } catch (error) { /* Scrolling works when browser storage is unavailable. */ }
    let animation;
    let duration = 0;
    let distance = 0;
    let drag = null;
    let suppressClick = false;
    const wrap = value => ((value % duration) + duration) % duration;
    function syncPosition() {
        if (!duration) return;
        // A shared wall-clock phase survives navigation and refresh without page-local state.
        if (drag) return;
        const phase = paused ? pausedPhase * duration : wrap(Date.now() + offset);
        if (animation) {
            animation.currentTime = phase;
            if (paused) animation.pause();
            else animation.play();
        } else {
            track.style.setProperty('animation-delay', `${-phase}ms`, 'important');
            track.style.setProperty('animation-play-state', paused ? 'paused' : 'running', 'important');
        }
    }
    function cachePlayback() {
        try { window.localStorage.setItem(playbackKey, JSON.stringify({paused, phase: pausedPhase})); } catch (error) {}
    }
    function updateToggle() {
        if (!toggle) return;
        toggle.hidden = false;
        toggle.setAttribute('aria-pressed', String(paused));
        const label = paused ? toggle.dataset.playLabel : toggle.dataset.pauseLabel;
        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('title', label);
        toggle.querySelector('i').className = `fa-solid ${paused ? 'fa-play' : 'fa-pause'}`;
    }
    function updateSpeed() {
        if (drag) return;
        const width = group.getBoundingClientRect().width;
        if (width <= 0 || width === distance) return;
        distance = width;
        duration = Math.max(18000, distance / 65 * 1000) / 0.7;
        if (animation) animation.cancel();
        if (typeof track.animate === 'function') {
            // Independent of site-wide CSS rules that shorten or disable animations.
            animation = track.animate([
                {transform: 'translateX(0)'},
                {transform: `translateX(-${distance}px)`}
            ], {duration, iterations: Infinity, easing: 'linear'});
        } else {
            track.style.setProperty('animation', `ranking-ticker-scroll ${duration}ms linear infinite`, 'important');
        }
        syncPosition();
    }
    updateSpeed();
    updateToggle();
    if (toggle) toggle.addEventListener('click', () => {
        if (paused) {
            paused = false;
            offset = wrap(pausedPhase * duration - Date.now());
            try { window.sessionStorage.setItem(storageKey, String(offset)); } catch (error) {}
        } else {
            paused = true;
            pausedPhase = wrap(animation ? animation.currentTime || 0 : Date.now() + offset) / duration;
        }
        syncPosition();
        cachePlayback();
        updateToggle();
    });
    if (window.ResizeObserver) new ResizeObserver(updateSpeed).observe(group);
    else window.addEventListener('resize', updateSpeed);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (animation && !paused) animation.pause();
        } else {
            syncPosition();
        }
    });
    window.addEventListener('pageshow', syncPosition);
    viewport.addEventListener('dragstart', event => event.preventDefault());
    viewport.addEventListener('pointerdown', event => {
        if (!animation || event.button !== 0 || event.isPrimary === false) return;
        suppressClick = false;
        drag = {id: event.pointerId, x: event.clientX, time: wrap(animation.currentTime || 0), moved: false};
        animation.pause();
    });
    window.addEventListener('pointermove', event => {
        if (!drag || event.pointerId !== drag.id) return;
        const movement = event.clientX - drag.x;
        if (!drag.moved && Math.abs(movement) < 5) return;
        drag.moved = true;
        viewport.classList.add('is-dragging');
        animation.currentTime = wrap(drag.time - movement / distance * duration);
        event.preventDefault();
    }, {passive: false});
    function release() {
        if (!drag) return;
        if (drag.moved) {
            suppressClick = true;
            if (paused) pausedPhase = wrap(animation.currentTime || 0) / duration;
            offset = wrap((animation.currentTime || 0) - Date.now());
            try { window.sessionStorage.setItem(storageKey, String(offset)); } catch (error) {}
            cachePlayback();
        }
        drag = null;
        viewport.classList.remove('is-dragging');
        updateSpeed();
        syncPosition();
    }
    window.addEventListener('pointerup', event => { if (drag && event.pointerId === drag.id) release(); });
    window.addEventListener('pointercancel', event => { if (drag && event.pointerId === drag.id) release(); });
    window.addEventListener('blur', release);
    viewport.addEventListener('click', event => {
        if (suppressClick && event.detail !== 0) {
            suppressClick = false;
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
})();
