(function($) {
    'use strict';

    window.stpGamePackages = window.stpGamePackages || {};

    // حذف بسته با تأیید
    $(document).on('click', '.stp-delete-package', function(e) {
        e.preventDefault();
        if (!confirm(stpGamePackages.strings?.confirmDelete || 'آیا مطمئنید می‌خواهید این بسته را حذف کنید؟')) {
            return;
        }
        var $btn = $(this);
        var id = $btn.data('id');
        $.ajax({
            url: stpGamePackages.ajaxUrl,
            method: 'POST',
            data: {
                action: 'stp_delete_game_package',
                id: id,
                nonce: stpGamePackages.nonce
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data?.message || 'خطا در حذف بسته.');
                }
            },
            error: function() {
                alert('خطای شبکه.');
            }
        });
    });

    // اعتبارسنجی مانیفست در صفحه ویرایش
    $(document).on('click', '.stp-validate-manifest', function() {
        var raw = $('#manifest').val();
        try {
            var parsed = JSON.parse(raw);
            if (parsed.schema_version !== '1.3') {
                alert('مانیفست باید دارای schema_version = "1.3" باشد.');
                return;
            }
            alert('مانیفست معتبر است.');
        } catch (e) {
            alert('JSON نامعتبر: ' + e.message);
        }
    });

    // پیش‌نمایش مانیفست در صفحه بررسی
    $(document).on('click', '.stp-preview-manifest', function() {
        var raw = $('#manifest-preview').text();
        try {
            var parsed = JSON.parse(raw);
            var formatted = JSON.stringify(parsed, null, 2);
            $('#manifest-preview').text(formatted);
            $(this).hide();
        } catch (e) {
            // ignore
        }
    });

    // تصمیم‌گیری بررسی با تأیید
    $(document).on('click', '.stp-review-approve', function(e) {
        if (!confirm(stpGamePackages.strings?.confirmApprove || 'با تأیید این بسته، بازی برای اتصال به درس‌های خارجی آزاد می‌شود. آیا ادامه می‌دهید؟')) {
            e.preventDefault();
        }
    });

    $(document).on('click', '.stp-review-reject', function(e) {
        if (!confirm(stpGamePackages.strings?.confirmReject || 'با رد این بسته، بازی غیرفعال می‌شود و در درس‌های موجود نمایش داده نمی‌شود. آیا ادامه می‌دهید؟')) {
            e.preventDefault();
        }
    });

})(jQuery);