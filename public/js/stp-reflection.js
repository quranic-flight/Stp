/**
 * stp-reflection.js — فرم پاسخ سرنخ‌ها
 * قابلیت‌ها: متن، ضبط صدا (MediaRecorder)، آپلود فایل، ارسال
 */
(function($){
    'use strict';

    const S = stpReflection.strings;

    $(document).ready(function(){
        initSubmitButtons();
        initRecordButtons();
        initFileUploads();
        initEditButtons();
    });

    // ── ارسال پاسخ ─────────────────────────────────────────────────
    function initSubmitButtons(){
        $(document).on('click', '.stp-submit-btn', function(){
            const $form    = $(this).closest('.stp-answer-form');
            const clueId   = $form.data('clue');
            const lessonId = $form.data('lesson');
            const text     = $form.find('.stp-answer-text').val().trim();
            const mediaUrl = $form.data('media-url') || '';
            const mediaType= $form.data('media-type') || '';
            const $status  = $form.find('.stp-submit-status');

            if ( ! text && ! mediaUrl ){
                $status.text( S.textOrMedia ).addClass('stp-status--error');
                return;
            }

            $status.text( S.sending ).removeClass('stp-status--error').addClass('stp-status--sending');
            $(this).prop('disabled', true);

            $.post( stpReflection.ajaxUrl, {
                action:     'stp_submit_reflection',
                nonce:      stpReflection.nonce,
                clue_id:    clueId,
                lesson_id:  lessonId,
                response:   text,
                media_url:  mediaUrl,
                media_type: mediaType,
            }, function(res){
                if ( res.success ){
                    $status.text( S.sent )
                           .removeClass('stp-status--sending stp-status--error')
                           .addClass('stp-status--ok');
                    /* بازسازی کارت به حالت «پاسخ داده» */
                    const $card = $form.closest('.stp-clue-card');
                    $card.addClass('stp-clue--answered');
                    const savedHtml = `
                        <div class="stp-prev-answer">
                            ${ text ? `<p class="stp-prev-text">${escHtml(text)}</p>` : '' }
                            ${ mediaUrl ? renderMediaPreview(mediaUrl, mediaType) : '' }
                            <button class="stp-edit-answer-btn" data-clue="${clueId}">✏️ ویرایش پاسخ</button>
                        </div>
                        <div class="stp-edit-form" style="display:none">${$form[0].outerHTML}</div>
                    `;
                    $card.find('.stp-clue-form').html(savedHtml);
                } else {
                    $status.text( res.data || S.error )
                           .removeClass('stp-status--sending')
                           .addClass('stp-status--error');
                    $form.find('.stp-submit-btn').prop('disabled', false);
                }
            }).fail(function(){
                $status.text(S.error).removeClass('stp-status--sending').addClass('stp-status--error');
                $form.find('.stp-submit-btn').prop('disabled', false);
            });
        });
    }

    // ── ضبط صدا (MediaRecorder API) ────────────────────────────────
    function initRecordButtons(){
        let mediaRecorder = null;
        let chunks        = [];

        $(document).on('click', '.stp-record-btn', function(){
            const $btn  = $(this);
            const $form = $btn.closest('.stp-answer-form');

            if ( $btn.hasClass('stp-recording') ){
                /* توقف ضبط */
                if ( mediaRecorder ) mediaRecorder.stop();
                $btn.text('🎙️ ضبط صدا').removeClass('stp-recording');
                return;
            }

            /* شروع ضبط */
            navigator.mediaDevices.getUserMedia({ audio: true })
                .then(function(stream){
                    chunks        = [];
                    mediaRecorder = new MediaRecorder(stream);

                    mediaRecorder.ondataavailable = e => chunks.push(e.data);

                    mediaRecorder.onstop = function(){
                        stream.getTracks().forEach(t => t.stop());
                        const blob = new Blob(chunks, { type: 'audio/webm' });
                        const file = new File([blob], `voice-${Date.now()}.webm`, { type: 'audio/webm' });
                        uploadMedia( file, $form );
                    };

                    mediaRecorder.start();
                    $btn.text('⏹ توقف ضبط').addClass('stp-recording');
                })
                .catch(function(){
                    alert('دسترسی به میکروفون رد شد. لطفاً اجازه دسترسی بدهید.');
                });
        });
    }

    // ── آپلود فایل ─────────────────────────────────────────────────
    function initFileUploads(){
        $(document).on('change', '.stp-file-input', function(){
            const file  = this.files[0];
            const $form = $(this).closest('.stp-answer-form');
            if ( file ) uploadMedia( file, $form );
        });
    }

    function uploadMedia( file, $form ){
        const maxBytes = stpReflection.maxFileMB * 1024 * 1024;
        if ( file.size > maxBytes ){
            alert(`حجم فایل بیش از ${stpReflection.maxFileMB} مگابایت است`);
            return;
        }

        const $preview = $form.find('.stp-media-preview');
        $preview.html(`<span class="stp-uploading">${S.uploading}</span>`);

        const formData = new FormData();
        formData.append('action', 'stp_upload_reflection_media');
        formData.append('nonce',  stpReflection.nonce);
        formData.append('file',   file);

        $.ajax({
            url:         stpReflection.ajaxUrl,
            type:        'POST',
            data:        formData,
            processData: false,
            contentType: false,
            success: function(res){
                if ( res.success ){
                    $form.data('media-url',  res.data.url);
                    $form.data('media-type', res.data.type);
                    $preview.html( renderMediaPreview(res.data.url, res.data.type) );
                } else {
                    $preview.html(`<span class="stp-error">${res.data || S.error}</span>`);
                }
            },
            error: function(){
                $preview.html(`<span class="stp-error">${S.error}</span>`);
            }
        });
    }

    // ── دکمه ویرایش پاسخ ───────────────────────────────────────────
    function initEditButtons(){
        $(document).on('click', '.stp-edit-answer-btn', function(){
            const $card  = $(this).closest('.stp-clue-card');
            const $prev  = $card.find('.stp-prev-answer');
            const $edit  = $card.find('.stp-edit-form');
            $prev.hide();
            $edit.show();
        });
    }

    // ── helpers ─────────────────────────────────────────────────────
    function renderMediaPreview( url, type ){
        if ( type === 'audio' ){
            return `<audio controls src="${url}" class="stp-media-player"></audio>`;
        } else if ( type === 'video' ){
            return `<video controls src="${url}" class="stp-media-player" style="max-height:180px"></video>`;
        } else if ( type === 'image' ){
            return `<img src="${url}" class="stp-media-img" alt="">`;
        }
        return `<a href="${url}" target="_blank">فایل</a>`;
    }

    function escHtml( str ){
        return str.replace(/&/g,'&amp;').replace(/</g,'&lt;')
                  .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

})(jQuery);
