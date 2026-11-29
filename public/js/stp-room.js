/**
 * stp-room.js — کلاس مجازی فرانت‌اند
 * Jitsi embed + Q&A زنده + شمارش معکوس + حضور خودکار
 */
(function($){
    'use strict';

    const S          = stpRoom.strings;
    const ajaxUrl    = stpRoom.ajaxUrl;
    const nonce      = stpRoom.nonce;
    let   pollTimer  = null;
    let   jitsiApi   = null;

    $(document).ready(function(){
        const $wrap = $('.stp-room-wrap');
        if ( ! $wrap.length ) return;

        const sessionId = $wrap.data('session');

        initJitsi( sessionId );
        initQAForm( sessionId );
        initReactions();
        initCountdown();
        initQAPolling( sessionId );
    });

    // ── Jitsi Embed ────────────────────────────────────────────────
    function initJitsi( sessionId ){
        const $mount = $('#stp-jitsi-mount');
        if ( ! $mount.length ) return;

        const room   = $('#stp-jitsi-room').val();
        const domain = $('#stp-jitsi-domain').val() || 'meet.jit.si';
        if ( ! room ) return;

        // صبر برای لود external_api.js
        let tries = 0;
        const tryInit = setInterval(function(){
            if ( typeof JitsiMeetExternalAPI === 'undefined' ) {
                tries++;
                if ( tries < 50 ) return;
                clearInterval(tryInit);
                const url = 'https://' + encodeURIComponent(domain).replace(/%2F/g,'') + '/' + encodeURIComponent(room);
                $mount.html('<div style="padding:28px;color:#fff;text-align:center;direction:rtl">'
                    + 'ارتباط با کلاس آماده نشد. <a href="' + url + '" target="_blank" rel="noopener" style="color:#ffd54f">ورود مستقیم به Jitsi</a></div>');
                return;
            }
            clearInterval(tryInit);

            const options = {
                roomName:          room,
                parentNode:        document.getElementById('stp-jitsi-mount'),
                lang:              'fa',
                width:             '100%',
                height:            420,
                configOverwrite: {
                    prejoinPageEnabled:        false,
                    startWithAudioMuted:       false,
                    startWithVideoMuted:       false,
                    disableDeepLinking:        true,
                    enableWelcomePage:         false,
                    toolbarButtons: [
                        'microphone','camera','closedcaptions',
                        'desktop','fullscreen','fodeviceselection',
                        'hangup','chat','raisehand','tileview',
                    ],
                },
                interfaceConfigOverwrite: {
                    SHOW_JITSI_WATERMARK:    false,
                    SHOW_BRAND_WATERMARK:    false,
                    TOOLBAR_ALWAYS_VISIBLE:  true,
                    DEFAULT_REMOTE_DISPLAY_NAME: 'دانش‌آموز',
                },
            };

            jitsiApi = new JitsiMeetExternalAPI( domain, options );

            /* ثبت حضور وقتی وارد تماس شد */
            jitsiApi.addEventListener('videoConferenceJoined', function(){
                $.post( ajaxUrl, {
                    action:     'stp_mark_joined',
                    nonce:      nonce,
                    session_id: sessionId,
                });
            });

            /* ثبت خروج */
            jitsiApi.addEventListener('videoConferenceLeft', function(){
                $.post( ajaxUrl, {
                    action:     'stp_mark_left',
                    nonce:      nonce,
                    session_id: sessionId,
                });
            });

            /* هنگام بستن صفحه هم خروج را ثبت کن */
            window.addEventListener('beforeunload', function(){
                navigator.sendBeacon( ajaxUrl,
                    new URLSearchParams({
                        action:     'stp_mark_left',
                        nonce:      nonce,
                        session_id: sessionId,
                    })
                );
            });
        }, 300 );
    }

    // ── فرم Q&A ─────────────────────────────────────────────────────
    function initQAForm( sessionId ){
        const $input   = $('#stp-q-input');
        const $submit  = $('#stp-q-submit');
        const $status  = $('#stp-q-status');
        const $counter = $('#stp-q-counter');

        if ( ! $input.length ) return;

        // شمارنده کاراکتر
        $input.on('input', function(){
            const len = $(this).val().length;
            $counter.text( len + '/۴۰۰' );
        });

        $submit.on('click', function(){
            const q = $input.val().trim();
            if ( ! q ){
                $status.text(S.empty).addClass('stp-status-error');
                return;
            }

            $submit.prop('disabled', true);
            $status.text(S.sending).removeClass('stp-status-error stp-status-ok');

            $.post( ajaxUrl, {
                action:     'stp_post_question',
                nonce:      nonce,
                session_id: sessionId,
                question:   q,
            }, function(res){
                if ( res.success ){
					$status.text(S.sent).addClass('stp-status-ok');
					$input.val('');
					$counter.text('۰/۴۰۰');
					$submit.prop('disabled', false);

					/* اضافه کردن فوری به لیست */
                    const $list = $('#stp-qa-list');
                    $list.find('.stp-qa-empty').remove();
                    $list.prepend( res.data.html );
                } else {
                    $status.text( res.data || S.maxQ ).addClass('stp-status-error');
                    $submit.prop('disabled', false);
                }
            }).fail(function(){
                $status.text('خطای شبکه').addClass('stp-status-error');
                $submit.prop('disabled', false);
            });
        });

        // ارسال با Ctrl+Enter
        $input.on('keydown', function(e){
            if ( e.ctrlKey && e.which === 13 ) $submit.trigger('click');
        });
    }

    // ── واکنش به سوال ───────────────────────────────────────────────
    function initReactions(){
        $(document).on('click', '.stp-react-btn', function(){
            const $btn = $(this);
            const id   = $btn.data('id');

            /* جلوگیری از کلیک مکرر */
            if ( $btn.data('reacted') ) return;
            $btn.data('reacted', true).addClass('stp-reacted');

            const $count = $btn.find('.stp-react-count');
            $count.text( parseInt($count.text() || 0) + 1 );

            $.post( ajaxUrl, {
                action: 'stp_react_qa',
                nonce:  nonce,
                id:     id,
            });
        });
    }

    // ── پولینگ Q&A (هر ۱۰ ثانیه در جلسه زنده) ──────────────────────
    function initQAPolling( sessionId ){
        const $list = $('#stp-qa-list');
        if ( ! $list.length ) return;

        let lastCount = $list.find('.stp-qa-card').length;

        pollTimer = setInterval(function(){
            $.post( ajaxUrl, {
                action:     'stp_poll_qa',
                nonce:      nonce,
                session_id: sessionId,
            }, function(res){
                if ( ! res.success ) return;
                if ( res.data.count !== lastCount ){
                    lastCount = res.data.count;
                    $list.html( res.data.html );
                }
            });
        }, 10000 );
    }

    // ── شمارش معکوس ─────────────────────────────────────────────────
    // اقدام ۴: محاسبه بر اساس ساعت سرور (نه ساعت محلی کاربر)
    function initCountdown(){
        const $cd = $('#stp-countdown');
        if ( ! $cd.length ) return;

        const sessionTimestamp = parseInt( $cd.data('time') ) * 1000;

        /* اختلاف ساعت سرور و کلاینت — از wp_localize_script می‌آید */
        const serverNow  = ( stpRoom.serverTime || 0 ) * 1000;
        const clientNow  = Date.now();
        const clockDrift = serverNow ? ( serverNow - clientNow ) : 0;

        function tick(){
            const now  = Date.now() + clockDrift;
            const diff = sessionTimestamp - now;
            if ( diff <= 0 ){
                $cd.html('<span style="color:#27500A;font-weight:600">جلسه باید الان شروع شده باشد — صبر کنید...</span>');
                return;
            }
            const h = Math.floor( diff / 3600000 );
            const m = Math.floor( (diff % 3600000) / 60000 );
            const s = Math.floor( (diff % 60000) / 1000 );
            $cd.html(
                `<span class="stp-cd-unit">${pad(h)}</span>ساعت &nbsp;` +
                `<span class="stp-cd-unit">${pad(m)}</span>دقیقه &nbsp;` +
                `<span class="stp-cd-unit">${pad(s)}</span>ثانیه`
            );
            setTimeout( tick, 1000 );
        }
        tick();
    }

    function pad(n){ return String(n).padStart(2,'0'); }

    // ── پاک‌سازی هنگام خروج ─────────────────────────────────────────
    window.addEventListener('unload', function(){
        if ( pollTimer ) clearInterval( pollTimer );
        if ( jitsiApi  ) jitsiApi.dispose();
    });

})(jQuery);
