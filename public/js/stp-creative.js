/**
 * stp-creative.js — چالش خلاق، بانک ایده، ذهن‌آزمای
 */
(function($){
    'use strict';

    const S       = stpCreative.strings;
    const ajaxUrl = stpCreative.ajaxUrl;
    const nonce   = stpCreative.nonce;

    $(document).ready(function(){
        initChallengeSubmit();
        initMediaRecorder();
        initFileUpload();
        initEditButtons();
        initOQSubmit();
        initVoting();
    });

    // ── ارسال چالش ─────────────────────────────────────────────────
    function initChallengeSubmit(){
        $(document).on('click', '.stp-ch-submit-btn', function(){
            const $form      = $(this).closest('.stp-ch-form');
            const challengeId = $form.data('challenge');
            const lessonId    = $form.data('lesson');
            const text        = $form.find('.stp-ch-text').val().trim();
            const mediaUrl    = $form.data('media-url')  || '';
            const mediaType   = $form.data('media-type') || '';
            const aiPrompt    = $form.find('.stp-ai-prompt').val().trim();
            const $status     = $form.find('.stp-ch-status');

            if ( ! text && ! mediaUrl ){
                $status.text('لطفاً متن بنویسید یا فایل آپلود کنید')
                       .addClass('stp-status--error');
                return;
            }

            /* ۴.۳ نیت‌آموزی: تا نیت تأیید نشود ارسال انجام نمی‌شود */
            if ( $form.find('.stp-ch-niyyah-check').length &&
                 ! $form.find('.stp-ch-niyyah-check').is(':checked') ){
                $status.text('لطفاً ابتدا لحظه‌ی نیت را تأیید کن 🌱')
                       .addClass('stp-status--error');
                $form.find('.stp-ch-niyyah').css('background','#fff3e0');
                return;
            }

            $(this).prop('disabled', true);
            $status.text(S.sending).removeClass('stp-status--error stp-status--ok');

            $.post( ajaxUrl, {
                action:       'stp_submit_challenge',
                nonce,
                challenge_id: challengeId,
                lesson_id:    lessonId,
                content_text: text,
                media_url:    mediaUrl,
                media_type:   mediaType,
                ai_prompt:    aiPrompt,
            }, function(res){
                if ( res.success ){
                    $status.text(S.sent).addClass('stp-status--ok');
                    /* جایگزینی فرم با پیام تأیید */
                    const $card = $form.closest('.stp-challenge-card');
                    $card.addClass('stp-challenge--done');
                    $form.html(`
                        <div class="stp-ch-submitted">
                            ${text ? `<p class="stp-ch-prev-text">${escHtml(text.slice(0,200))}</p>` : ''}
                            <span class="stp-badge stp-badge--amber">⏳ در انتظار تأیید مربی</span>
                        </div>`);
                } else {
                    $status.text(res.data || S.error).addClass('stp-status--error');
                    $form.find('.stp-ch-submit-btn').prop('disabled', false);
                }
            }).fail(function(){
                $status.text(S.error).addClass('stp-status--error');
                $form.find('.stp-ch-submit-btn').prop('disabled', false);
            });
        });
    }

    // ── ضبط صدا (MediaRecorder) ─────────────────────────────────────
    function initMediaRecorder(){
        let recorder = null;
        let chunks   = [];

        $(document).on('click', '.stp-ch-record', function(){
            const $btn  = $(this);
            const $form = $btn.closest('.stp-ch-form, .stp-answer-form');

            if ( $btn.hasClass('stp-recording') ){
                if (recorder) recorder.stop();
                $btn.text('🎙️ ضبط صدا').removeClass('stp-recording');
                return;
            }

            navigator.mediaDevices.getUserMedia({ audio: true })
                .then(function(stream){
                    chunks  = [];
                    recorder = new MediaRecorder(stream);
                    recorder.ondataavailable = e => chunks.push(e.data);
                    recorder.onstop = function(){
                        stream.getTracks().forEach(t => t.stop());
                        const blob = new Blob(chunks, { type:'audio/webm' });
                        const file = new File([blob], `voice-${Date.now()}.webm`, { type:'audio/webm' });
                        uploadMedia(file, $form);
                    };
                    recorder.start();
                    $btn.text('⏹ توقف ضبط').addClass('stp-recording');
                })
                .catch(function(){
                    alert('دسترسی به میکروفون رد شد.');
                });
        });
    }

    // ── آپلود فایل ─────────────────────────────────────────────────
    function initFileUpload(){
        $(document).on('change', '.stp-ch-file', function(){
            const file  = this.files[0];
            const $form = $(this).closest('.stp-ch-form, .stp-answer-form');
            if (file) uploadMedia(file, $form);
        });
    }

    function uploadMedia(file, $form){
        const maxBytes = stpCreative.maxFileMB * 1024 * 1024;
        if (file.size > maxBytes){
            alert(`حجم فایل بیش از ${stpCreative.maxFileMB} مگابایت است`);
            return;
        }

        const $preview = $form.find('.stp-ch-media-preview');
        $preview.html(`<span class="stp-uploading">${S.uploading}</span>`);

        const fd = new FormData();
        fd.append('action', 'stp_upload_challenge_media');
        fd.append('nonce',  nonce);
        fd.append('file',   file);

        $.ajax({
            url: ajaxUrl, type:'POST',
            data: fd, processData:false, contentType:false,
            success: function(res){
                if (res.success){
                    $form.data('media-url',  res.data.url);
                    $form.data('media-type', res.data.type);
                    $preview.html( renderMedia(res.data.url, res.data.type) );
                } else {
                    $preview.html(`<span class="stp-cr-error">${res.data||S.error}</span>`);
                }
            },
            error: function(){
                $preview.html(`<span class="stp-cr-error">${S.error}</span>`);
            }
        });
    }

    // ── ویرایش پاسخ ────────────────────────────────────────────────
    function initEditButtons(){
        $(document).on('click', '.stp-edit-sub-btn', function(){
            const $card = $(this).closest('.stp-challenge-card');
            $card.find('.stp-ch-submitted').hide();
            $card.find('.stp-ch-edit-form').show();
        });
    }

    // ── ذهن‌آزمای ───────────────────────────────────────────────────
    function initOQSubmit(){
        $(document).on('click', '.stp-oq-submit-btn', function(){
            const $form    = $(this).closest('.stp-oq-form');
            const qId      = $form.data('qid');
            const lessonId = $form.data('lesson');
            const text     = $form.find('.stp-oq-text').val().trim();
            const $status  = $form.find('.stp-oq-status');

            if (text.length < 5){
                $status.text('پاسخ خیلی کوتاه است').addClass('stp-status--error');
                return;
            }

            $(this).prop('disabled', true);
            $status.text(S.sending).removeClass('stp-status--error stp-status--ok');

            $.post(ajaxUrl, {
                action:      'stp_submit_oq_response',
                nonce,
                question_id: qId,
                lesson_id:   lessonId,
                response:    text,
            }, function(res){
                if (res.success){
                    $status.text(S.oqSent).addClass('stp-status--ok');
                } else {
                    $status.text(res.data || S.error).addClass('stp-status--error');
                    $form.find('.stp-oq-submit-btn').prop('disabled', false);
                }
            }).fail(function(){
                $status.text(S.error).addClass('stp-status--error');
                $form.find('.stp-oq-submit-btn').prop('disabled', false);
            });
        });
    }

    // ── رأی‌گیری بانک ایده ─────────────────────────────────────────
    function initVoting(){
        $(document).on('click', '.stp-vote-btn:not([disabled])', function(){
            const $btn   = $(this);
            const ideaId = $btn.data('id');

            $btn.prop('disabled', true);

            $.post(ajaxUrl, {
                action:  'stp_vote_idea',
                nonce,
                idea_id: ideaId,
            }, function(res){
                if (res.success){
                    $btn.find('.stp-vote-count').text(res.data.votes);
                    $btn.addClass('stp-voted');
                    showToast(S.voted);
                } else {
                    const msg = res.data === 'already_voted' ? S.alreadyVoted
                              : res.data === 'own_idea'      ? S.ownIdea
                              : S.error;
                    showToast(msg);
                    if (res.data !== 'own_idea') $btn.prop('disabled', false);
                }
            }).fail(function(){
                $btn.prop('disabled', false);
                showToast(S.error);
            });
        });
    }

    // ── helpers ─────────────────────────────────────────────────────
    function renderMedia(url, type){
        if (type === 'audio')
            return `<audio controls src="${url}" class="stp-media-player"></audio>`;
        if (type === 'video')
            return `<video controls src="${url}" class="stp-media-player" style="max-height:180px"></video>`;
        if (type === 'image')
            return `<img src="${url}" class="stp-media-img" alt="">`;
        return `<a href="${url}" target="_blank">فایل</a>`;
    }

    function escHtml(s){
        return String(s)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    let toastTimer = null;
    function showToast(msg){
        let $t = $('#stp-creative-toast');
        if (!$t.length){
            $t = $('<div id="stp-creative-toast" class="stp-toast"></div>').appendTo('body');
        }
        $t.text(msg).addClass('stp-toast--visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function(){
            $t.removeClass('stp-toast--visible');
        }, 3000);
    }

})(jQuery);
