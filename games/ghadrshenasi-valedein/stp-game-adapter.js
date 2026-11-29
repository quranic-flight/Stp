// پل ارتباطی بازی‌های خارجی — قرارداد stp-game-v1 (داخل iframe)
(function () {
    'use strict';
    const ADAPTER_TYPE = 'stp-game-adapter';
    const VERSION = '1.1.0';

    if (window.parent === window) {
        console.log('[STP Game] اجرای مستقل؛ پل ارتباطی غیرفعال است.');
        return;
    }

    const parentOrigin = (() => {
        try { return new URL(document.referrer || window.location.href).origin; }
        catch (e) { return window.location.origin; }
    })();

    function post(action, payload) {
        window.parent.postMessage({ type: ADAPTER_TYPE, action, version: VERSION, ...payload }, parentOrigin);
    }

    window.addEventListener('message', (event) => {
        if (event.source !== window.parent || event.origin !== parentOrigin) return;
        if (!event.data || event.data.type !== ADAPTER_TYPE) return;
        if (event.data.action === 'error') console.warn('[STP Game]', event.data.message || 'خطای اتصال');
        if (event.data.action === 'error' || event.data.action === 'result-received') {
            window.dispatchEvent(new CustomEvent('stp-game-result', { detail: event.data }));
        }
    });

    window.STPGame = {
        version: VERSION,
        isEmbedded: () => true,
        reportScore: (dimensions, traits) => post('score', { dimensions: dimensions || {}, traits: traits || {} }),
        reportPledge: (key, text, dimension, trait) => post('pledge', { key, text: text || '', dimension: dimension || '', trait: trait || '' }),
        finish: (events, reflections) => post('complete', { events: Array.isArray(events) ? events : [], reflections: reflections && typeof reflections === 'object' ? reflections : {} }),
        ready: (gameSlug) => post('ready', { gameSlug: gameSlug || 'ghadrshenasi-valedein' })
    };
})();
