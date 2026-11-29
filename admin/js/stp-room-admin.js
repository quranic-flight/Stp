/**
 * stp-room-admin.js — کنترل جلسه توسط مربی
 */
(function($){
    'use strict';

    const ajaxUrl = stpRoom.ajaxUrl;
    const nonce   = stpRoom.nonce;
    let   qaTimer = null;

    $(document).ready(function(){
        initStartEnd();
        initPinQuestion();
        initLiveQARefresh();
    });

    // ── شروع / پایان جلسه ──────────────────────────────────────────
    function initStartEnd(){

        $('#stp-start-btn').on('click', function(){
            if ( ! confirm('جلسه را شروع کنید؟ لینک ورود به دانش‌آموزان ارسال می‌شود.') ) return;
            const id = $(this).data('id');

            $.post( ajaxUrl, { action:'stp_start_session', nonce, id },
                function(res){
                    if (res.success) location.reload();
                }
            );
        });

        $('#stp-end-btn').on('click', function(){
            const recUrl = prompt('آدرس فایل ضبط را وارد کنید (اختیاری):') || '';
            if ( ! confirm('جلسه را پایان دهید؟') ) return;
            const id = $(this).data('id');

            $.post( ajaxUrl, {
                action: 'stp_end_session', nonce, id,
                recording_url: recUrl,
            }, function(res){
                if (res.success) location.reload();
            });
        });
    }

    // ── پین کردن سوال ──────────────────────────────────────────────
    function initPinQuestion(){
        $(document).on('click', '.stp-pin-btn', function(){
            const id   = $(this).data('id');
            const $btn = $(this);
            $btn.prop('disabled', true);

            $.post( ajaxUrl, { action:'stp_pin_question', nonce, id },
                function(res){
                    if (res.success){
                        // حذف پین قبلی
                        $('.stp-pin-label').remove();
                        $('.stp-qa-card').css({background:'', 'border-color':''});
                        // هایلایت سوال پین‌شده
                        const $card = $btn.closest('[id^="qa-"]');
                        $card.prepend('<div class="stp-pin-label">📌 پین شده</div>');
                        $card.css({background:'#fffde7','border-color':'#f9a825'});
                        $btn.remove();
                    }
                }
            );
        });
    }

    // ── رفرش زنده Q&A در پنل مربی ──────────────────────────────────
    function initLiveQARefresh(){
        const $list    = $('#stp-qa-list');
        const $refresh = $('#stp-qa-refresh');
        if ( ! $list.length || ! $refresh.length ) return;

        // session_id از URL
        const params    = new URLSearchParams(window.location.search);
        const sessionId = params.get('id');
        if ( ! sessionId ) return;

        qaTimer = setInterval(function(){
            $.post( ajaxUrl, {
                action:     'stp_get_live_qa',
                nonce,
                session_id: sessionId,
            }, function(res){
                if ( ! res.success ) return;
                const questions = res.data;
                let html = '';
                questions.forEach(function(q){
                    const pinned = q.is_pinned == 1;
                    html += `
                        <div id="qa-${q.id}" style="
                            padding:8px 10px;border-radius:6px;margin-bottom:6px;
                            background:${pinned?'#fffde7':'#f9f9f9'};
                            border:1px solid ${pinned?'#f9a825':'#e0e0e0'}">
                            <div style="font-size:12px;color:#888;margin-bottom:3px">
                                ${escHtml(q.student_name)}
                                ${pinned?'<span style="color:#f9a825">📌 پین شده</span>':''}
                            </div>
                            <p style="margin:0 0 6px;font-size:13px">${escHtml(q.question)}</p>
                            <div style="display:flex;gap:6px;align-items:center">
                                <span style="font-size:12px;color:#999">❤️ ${q.reactions}</span>
                                ${!pinned ? `<button class="button button-small stp-pin-btn" data-id="${q.id}">📌 پین</button>` : ''}
                            </div>
                        </div>`;
                });
                $list.html( html || '<p style="color:#999;font-size:13px">هنوز سوالی مطرح نشده.</p>' );
            });
        }, 8000 );
    }

    function escHtml(s){
        return String(s)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    window.addEventListener('unload', function(){
        if (qaTimer) clearInterval(qaTimer);
    });

})(jQuery);
