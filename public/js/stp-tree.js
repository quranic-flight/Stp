/**
 * stp-tree.js — تعامل درخت پیشرفت
 * وابستگی: jQuery (از وردپرس)
 */
(function($){
    'use strict';

    // ── ثابت‌ها ────────────────────────────────────────────────────
    const TOAST_DURATION = 3200;

    // ── راه‌اندازی ─────────────────────────────────────────────────
    $(document).ready(function(){
        initFruitClicks();
        initKeyboardNav();
        initAutoRefresh();
    });

    // ── کلیک روی میوه ──────────────────────────────────────────────
    function initFruitClicks(){
        $(document).on('click keypress', '.stp-fruit--done, .stp-fruit--active', function(e){
            if ( e.type === 'keypress' && e.which !== 13 ) return;

            const $fruit  = $(this);
            const title   = $fruit.data('title');
            const status  = $fruit.data('status');
            const lesson  = parseInt( $fruit.data('lesson') ) + 1;

            if ( status === 'approved' ){
                showToast( `🍎 درس ${lesson}: ${title} — با موفقیت تکمیل شده!` );
            } else if ( status === 'unlocked' ){
                showToast( `▶ درس ${lesson}: ${title} — هنوز در انتظار انجام است.` );
                // اسکرول به ردیف درس
                const $row = $(`.stp-lesson-row[data-lesson-id]`).filter(function(){
                    return parseInt($(this).find('.stp-lesson-num').text()) === lesson;
                });
                if ( $row.length ){
                    $('html,body').animate({
                        scrollTop: $row.offset().top - 80
                    }, 400 );
                    $row.addClass('stp-highlight');
                    setTimeout(() => $row.removeClass('stp-highlight'), 1800);
                }
            }
        });
    }

    // ── ناوبری کیبورد ──────────────────────────────────────────────
    function initKeyboardNav(){
        const $fruits = $('.stp-fruit--done, .stp-fruit--active');
        $fruits.on('keydown', function(e){
            if ( e.which === 39 || e.which === 40 ){        // ← →
                e.preventDefault();
                const idx = $fruits.index(this);
                $fruits.eq( idx + 1 ).focus();
            } else if ( e.which === 37 || e.which === 38 ){
                e.preventDefault();
                const idx = $fruits.index(this);
                $fruits.eq( idx - 1 ).focus();
            }
        });
    }

    // ── به‌روزرسانی خودکار هر ۶۰ ثانیه ────────────────────────────
    function initAutoRefresh(){
        const $wrap = $('.stp-tree-wrap');
        if ( ! $wrap.length ) return;

        const courseId = $wrap.data('course');
        if ( ! courseId ) return;

        setInterval(function(){
            $.post( stpTree.ajaxUrl, {
                action:    'stp_tree_data',
                nonce:     stpTree.nonce,
                course_id: courseId,
            }, function(res){
                if ( ! res.success ) return;
                updateFruitStatuses( res.data.statuses );
                updateProgressBar( res.data.completed, res.data.total );
            });
        }, 60000 );
    }

    // ── به‌روزرسانی وضعیت میوه‌ها ──────────────────────────────────
    function updateFruitStatuses( statuses ){
        $.each( statuses, function( idx, info ){
            const $fruit = $(`.stp-fruit[data-lesson="${idx}"]`);
            if ( ! $fruit.length ) return;

            const prevStatus = $fruit.data('status');
            if ( prevStatus === info.status ) return;

            // وضعیت جدید
            $fruit
                .removeClass('stp-fruit--locked stp-fruit--active stp-fruit--done')
                .addClass( 'stp-fruit--' + ( info.status === 'approved' ? 'done' :
                                              info.status === 'unlocked' ? 'active' : 'locked' ) )
                .attr('data-status', info.status);

            // انیمیشن باز شدن میوه
            if ( info.status === 'approved' && prevStatus !== 'approved' ){
                $fruit.addClass('stp-fruit--popping');
                setTimeout(() => $fruit.removeClass('stp-fruit--popping'), 600 );
                showToast( `🌟 یک میوه جدید روشن شد — درس ${parseInt(idx)+1}` );
            }
        });
    }

    // ── به‌روزرسانی نوار پیشرفت ────────────────────────────────────
    function updateProgressBar( completed, total ){
        const pct = total > 0 ? Math.round( completed / total * 100 ) : 0;
        $('.stp-progress-fill').css('width', pct + '%');
        $('.stp-stat-pill strong:first').text(completed);
    }

    // ── Toast پیام ─────────────────────────────────────────────────
    function showToast( msg ){
        const $toast = $('#stp-toast');
        $toast.text(msg).addClass('stp-toast--visible');
        clearTimeout( $toast.data('timer') );
        $toast.data('timer', setTimeout(function(){
            $toast.removeClass('stp-toast--visible');
        }, TOAST_DURATION ));
    }

})(jQuery);
