/**
 * stp-reflection-admin.js — پنل سرنخ‌ها و تأمل (مربی)
 *
 * این فایل در نسخهٔ ۳.۱۶.۰ از پکیج جا افتاده بود؛ صفحهٔ «پنل سرنخ‌ها و تأمل»
 * آن را با wp_enqueue_script صدا می‌زد ولی فایل وجود نداشت، بنابراین دکمه‌های
 * «برجسته کن» و «بهترین سوال» هیچ عملکردی نداشتند.
 */
(function($){
    'use strict';

    const ajaxUrl = stpRef.ajaxUrl;
    const nonce   = stpRef.nonce;

    $(document).ready(function(){
        initFlag();
        initBestQuestion();
    });

    // ── برجسته/عادی کردنِ یک پاسخ ──────────────────────────────────
    function initFlag(){
        $(document).on('click', '.stp-btn-flag', function(){
            const $btn  = $(this);
            const id    = $btn.data('id');
            const flag  = parseInt($btn.data('flag')) === 1 ? 1 : 0;

            $btn.prop('disabled', true);

            $.post(ajaxUrl, {
                action: 'stp_flag_reflection',
                nonce,
                id,
                flag,
            }, function(res){
                $btn.prop('disabled', false);
                if ( res.success ){
                    const $card = $('#ref-' + id);
                    if ( res.data.flagged ){
                        $card.css({'background':'#e8f5e9','border-color':'#66bb6a'});
                        $btn.text('✓ برجسته').css({'color':'#27500A','background':'#dcfce7'})
                            .data('flag', 0);
                    } else {
                        $card.css({'background':'#fff','border-color':'#e0e0e0'});
                        $btn.text('برجسته کن').css({'color':'','background':''})
                            .data('flag', 1);
                    }
                }
            }).fail(function(){
                $btn.prop('disabled', false);
            });
        });
    }

    // ── انتخاب بهترین سوال/تأمل ────────────────────────────────────
    function initBestQuestion(){
        $(document).on('click', '.stp-btn-best', function(){
            const $btn      = $(this);
            const id        = $btn.data('id');
            const lesson_id = $btn.data('lesson');

            if ( ! confirm('این پاسخ به‌عنوان بهترین سوال/تأملِ این درس ثبت می‌شود. ادامه می‌دهید؟') ) return;

            $btn.prop('disabled', true).text('در حال ثبت...');

            $.post(ajaxUrl, {
                action: 'stp_best_question',
                nonce,
                id,
                lesson_id,
            }, function(res){
                if ( res.success && res.data.ok ){
                    location.reload();
                } else {
                    $btn.prop('disabled', false).text('⭐ بهترین سوال');
                }
            }).fail(function(){
                $btn.prop('disabled', false).text('⭐ بهترین سوال');
            });
        });
    }

})(jQuery);
