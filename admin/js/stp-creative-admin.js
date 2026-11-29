/**
 * stp-creative-admin.js — پنل مربی لایه ۴
 */
(function($){
    'use strict';

    const ajaxUrl = stpCreative.ajaxUrl;
    const nonce   = stpCreative.nonce;

    $(document).ready(function(){
        initApprove();
        initShareOQ();
        initFeatureIdea();
    });

    // ── تأیید چالش ─────────────────────────────────────────────────
    function initApprove(){
        $(document).on('click', '.stp-approve-btn', function(){
            const $btn    = $(this);
            const subId   = $btn.data('id');
            const badge   = parseInt($btn.data('badge')) === 1;
            const bank    = parseInt($btn.data('bank'))  === 1;
            const $card   = $btn.closest('.stp-sub-card');
            const note    = $card.find('.stp-coach-note').val().trim();
            const $status = $card.find('.stp-approve-status');

            if ( bank && !confirm('این ایده به بانک ایده بین‌کلاسی اضافه می‌شود. ادامه می‌دهید؟') ) return;

            $btn.prop('disabled', true);
            $status.text('در حال ذخیره...');

            $.post(ajaxUrl, {
                action:        'stp_approve_submission',
                nonce,
                id:            subId,
                special_badge: badge ? 1 : 0,
                to_bank:       bank  ? 1 : 0,
                coach_note:    note,
            }, function(res){
                if (res.success){
                    /* آپدیت UI */
                    $card.css({'background':'#f0fdf4','border-color':'#86efac'});
                    let badges = '<span style="font-size:12px;color:#27500A">✓ تأیید شد</span>';
                    if (res.data.badge) badges += ' <span style="color:#f9a825">✦ کشف ویژه</span>';
                    if (res.data.bank)  badges += ' <span style="color:#7c3aed">💡 در بانک ایده</span>';
                    $card.find('.stp-approve-form').html(badges);
                } else {
                    $status.text(res.data || 'خطا').css('color','#c62828');
                    $btn.prop('disabled', false);
                }
            }).fail(function(){
                $status.text('خطای شبکه').css('color','#c62828');
                $btn.prop('disabled', false);
            });
        });
    }

    // ── اشتراک‌گذاری پاسخ ذهن‌آزمای ────────────────────────────────
    function initShareOQ(){
        $(document).on('click', '.stp-share-oq-btn', function(){
            const $btn = $(this);
            const id   = $btn.data('id');

            $btn.prop('disabled', true);

            $.post(ajaxUrl, {
                action: 'stp_share_oq_response',
                nonce,
                id,
            }, function(res){
                if (res.success){
                    $btn.replaceWith('<span style="font-size:12px;color:#27500A">✓ به اشتراک گذاشته شد</span>');
                } else {
                    $btn.prop('disabled', false);
                }
            });
        });
    }

    // ── انتخاب برترین ایده ماه ─────────────────────────────────────
    function initFeatureIdea(){
        $(document).on('click', '.stp-feature-btn', function(){
            if (!confirm('این ایده به عنوان برترین ایده ماه انتخاب می‌شود. ادامه می‌دهید؟')) return;

            const $btn = $(this);
            const id   = $btn.data('id');

            $btn.prop('disabled', true).text('در حال ذخیره...');

            $.post(ajaxUrl, {
                action: 'stp_feature_idea',
                nonce,
                id,
            }, function(res){
                if (res.success) location.reload();
                else $btn.prop('disabled', false).text('🏆 انتخاب برتر');
            });
        });
    }

})(jQuery);
