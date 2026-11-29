// پل ارتباطی بازی‌های خارجی — قرارداد stp-game-v1 (سمت میزبان)
(function () {
    'use strict';
    const VERSION = '1.1.0';
    const ADAPTER_TYPE = 'stp-game-adapter';
    const instances = new WeakMap();

    function makeId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        return 'stp-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }
    function clampScore(value) {
        const n = Number(value);
        return Number.isFinite(n) ? Math.max(0, Math.min(100, Math.round(n))) : 0;
    }
    function getInstanceBySource(source) {
        const frames = document.querySelectorAll('iframe.stp-game-frame');
        for (const frame of frames) {
            if (frame.contentWindow === source) return instances.get(frame) || null;
        }
        return null;
    }
    function send(instance, action, payload) {
        if (!instance || !instance.iframe.contentWindow) return;
        instance.iframe.contentWindow.postMessage({ type: ADAPTER_TYPE, action, version: VERSION, ...payload }, instance.targetOrigin);
    }
    function setStatus(instance, kind, message, canRetry) {
        const box = instance.statusElement;
        if (!box) return;
        box.textContent = '';
        box.dataset.state = kind;
        box.style.display = 'block';
        box.style.background = kind === 'success' ? '#e8f5e9' : (kind === 'error' ? '#ffebee' : '#fff8e1');
        box.style.color = kind === 'success' ? '#1b5e20' : (kind === 'error' ? '#b71c1c' : '#6d4c00');
        const text = document.createElement('span');
        text.textContent = message;
        box.appendChild(text);
        if (kind === 'success' && instance.reportUrl) {
            const link = document.createElement('a');
            link.href = instance.reportUrl;
            link.textContent = ' مشاهدهٔ کارنامه';
            link.style.marginInlineStart = '10px';
            box.appendChild(link);
        }
        if (canRetry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = 'تلاش دوباره';
            button.style.marginInlineStart = '10px';
            button.addEventListener('click', () => submit(instance, true));
            box.appendChild(button);
        }
    }
    async function submit(instance, isRetry) {
        if (instance.submitting || (!isRetry && instance.submitted)) return;
        if (!instance.payload) return;
        instance.submitting = true;
        instance.submitted = true;
        setStatus(instance, 'pending', isRetry ? 'در حال تلاش دوباره برای ثبت نتیجه…' : 'در حال ثبت نتیجه…', false);
        try {
            const response = await fetch(instance.apiBase + 'play-session', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': instance.nonce, 'Accept': 'application/json' },
                body: JSON.stringify(instance.payload)
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.ok !== true) {
                instance.submitted = false;
                instance.submitting = false;
                setStatus(instance, 'error', result?.message || 'ثبت نتیجه ناموفق بود؛ نتیجه هنوز ذخیره نشده است.', true);
                send(instance, 'error', { message: result?.message || 'ثبت نتیجه ناموفق بود.', code: result?.code || 'submit_failed' });
                return;
            }
            instance.submitting = false;
            setStatus(instance, 'success', result.code === 'duplicate' ? 'این نتیجه قبلاً ثبت شده بود؛ دادهٔ تکراری ساخته نشد.' : 'نتیجه با موفقیت ثبت شد.', false);
            send(instance, 'result-received', { result });
        } catch (error) {
            instance.submitted = false;
            instance.submitting = false;
            setStatus(instance, 'error', 'ارتباط با سرور برقرار نشد؛ نتیجه هنوز ذخیره نشده است.', true);
            send(instance, 'error', { message: 'ارتباط با سرور برقرار نشد.', code: 'network_error' });
        }
    }
    function handleMessage(event) {
        const data = event.data;
        if (!data || data.type !== ADAPTER_TYPE) return;
        const instance = getInstanceBySource(event.source);
        if (!instance || event.origin !== instance.targetOrigin) return;
        switch (data.action) {
            case 'ready':
                if (instance.connected) return;
                instance.connected = true;
                instance.gameSlug = String(data.gameSlug || '');
                send(instance, 'ready', { version: VERSION, idempotency_key: instance.idempotencyKey });
                break;
            case 'score':
                if (!instance.connected || !data.dimensions) return;
                Object.keys(data.dimensions).forEach((key) => { instance.scores[key] = clampScore(data.dimensions[key]); });
                if (data.traits) Object.keys(data.traits).forEach((key) => { instance.traits[key] = clampScore(data.traits[key]); });
                send(instance, 'score-received', {});
                break;
            case 'pledge':
                if (!instance.connected || !data.key) return;
                instance.pledge = { key: String(data.key), text: String(data.text || ''), dimension: String(data.dimension || ''), trait: String(data.trait || '') };
                send(instance, 'pledge-received', {});
                break;
            case 'complete':
                if (!instance.connected || instance.submitting || instance.submitted) return;
                if (Array.isArray(data.events)) instance.events = data.events.slice(0, 200);
                if (data.reflections && typeof data.reflections === 'object' && !Array.isArray(data.reflections)) {
                    const permitted = ['final_reflection', 'mentor_question', 'gift_message', 'empathy_text', 'misconception_summary'];
                    instance.reflections = {};
                    permitted.forEach((key) => {
                        const value = data.reflections[key];
                        if (typeof value === 'string' && value.trim() !== '') {
                            instance.reflections[key] = Array.from(value.trim()).slice(0, 5000).join('');
                        }
                    });
                }
                instance.payload = {
                    session: {
                        lesson_id: instance.lessonId,
                        completed: true,
                        duration_sec: Math.max(0, Math.round((performance.now() - instance.startedAt) / 1000)),
                        idempotency_key: instance.idempotencyKey,
                        package_version: instance.packageVersion
                    },
                    scores: instance.scores,
                    traits: instance.traits,
                    events: instance.events,
                    pledge: instance.pledge || {},
                    reflections: instance.reflections || {}
                };
                submit(instance, false);
                break;
            default:
                send(instance, 'error', { message: 'عملیات ناشناخته است.', code: 'unknown_action' });
        }
    }
    function init() {
        if (window.STPGameAdapter) return;
        document.querySelectorAll('.stp-game-container iframe.stp-game-frame').forEach((iframe) => {
            const container = iframe.closest('.stp-game-container');
            if (!container) return;
            instances.set(iframe, {
                iframe,
                targetOrigin: new URL(iframe.src, window.location.href).origin,
                lessonId: Number(container.dataset.lessonId || 0),
                nonce: container.dataset.nonce || '',
                apiBase: (container.dataset.apiBase || '').replace(/\/?$/, '/'),
                reportUrl: container.dataset.reportUrl || '',
                packageVersion: container.dataset.packageVersion || '',
                idempotencyKey: makeId(),
                startedAt: performance.now(),
                connected: false,
                submitted: false,
                submitting: false,
                scores: {},
                traits: {},
                events: [],
                pledge: null,
                reflections: {},
                payload: null,
                statusElement: container.querySelector('.stp-game-status')
            });
        });
        window.addEventListener('message', handleMessage);
        window.STPGameAdapter = { version: VERSION };
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
