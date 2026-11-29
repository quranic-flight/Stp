# گزارش نهایی اصلاح افزونه شجره طیبه

تاریخ اجرا: 2026-11-12

## محدوده

این نسخه از ZIP آپلودشده در یک workspace مستقل ساخته شده است. ZIP اصلی تغییر نکرده و commit پایهٔ repository نقطهٔ بازگشت کامل به نسخهٔ اولیه است.

## اصلاحات انجام‌شده

### ثبت نتیجه بازی خارجی

- endpoint رسمی بازی خارجی به `POST /wp-json/stp/v2/play-session` یکسان شد.
- selector اشتباه `stp-game-container` اصلاح شد و چند بازی در یک صفحه پشتیبانی می‌شود.
- payload رسمی شامل `session.completed`، مدت اجرا، نسخه package و `idempotency_key` شد.
- retry با همان کلید idempotency قابل کنترل است.
- ارتباط iframe با بررسی `event.source` و `event.origin` انجام می‌شود.
- استفاده از `postMessage('*')` از adapterهای اصلی حذف شد.
- نتیجه فقط پس از پاسخ موفق سرور به بازی اعلام می‌شود.
- کلید واقعی پیمان انتخابی ذخیره و ارسال می‌شود؛ گره پایان بازی دیگر به‌عنوان پیمان گزارش نمی‌شود.
- تراکنش و INSERT تکراری از `STP_Play_Session` حذف شد.

### هسته و دسترسی

- shortcodeهای مستقل `[stp_garden]` و `[stp_parent_panel]` اضافه شد.
- Bricks همچنان برای سازگاری حفظ شده، اما برای این دو قابلیت دیگر اجباری نیست.
- اجرای package خارجی به `lesson_id`، package approved و enrollment متصل شد.
- entry و base_path تأییدشده package استفاده می‌شود.
- تعریف‌های تکراری ستون‌های جدول `lessons` از schema پایه حذف شد.
- require و کامنت‌های تکراری در bootstrap حذف شد.

### رفع خطاها و مستندات

- خطای syntax قطعی `garden.js` رفع شد و کتاب زندگی دوباره داخل کارت شهید render می‌شود.
- قرارداد بازی در `docs/game-contract-v1.md` مستند شد.
- shortcodeها در `docs/shortcodes.md` مستند شدند.
- قواعد نگهداری و migration در `docs/maintenance.md` ثبت شد.
- تست ایستای قرارداد در `tests/static-contract-check.py` اضافه شد.

## commitها

```text
db3dbdf chore: capture uploaded plugin baseline
1e70b37 fix: stabilize external game result contract
261fa72 refactor: add core shortcodes and package access boundaries
```

## اعتبارسنجی انجام‌شده

- `python3 tests/static-contract-check.py` — موفق
- `node --check public/games/stp-game-adapter.js` — موفق
- `node --check games/hamrah-mahdi/stp-game-adapter.js` — موفق
- `node --check public/js/garden.js` — موفق
- `node --check public/js/parent-panel.js` — موفق
- `git diff --check` — موفق
- بررسی نبود endpoint قدیمی خارجی — موفق
- بررسی نبود wildcard در adapterهای اصلی — موفق
- بررسی نبود ستون تکراری در schema `lessons` — موفق

## مواردی که در این محیط قابل اجرای واقعی نبودند

PHP CLI و WordPress در sandbox موجود نبودند؛ بنابراین lint واقعی PHP، فعال‌سازی افزونه، query واقعی MySQL، تست REST، تست nonce و تست end-to-end با یک سایت WordPress اجرا نشد. پیش از نصب production باید روی clone سایت این سناریوها اجرا شوند:

1. فعال‌سازی یا به‌روزرسانی افزونه و بررسی migration.
2. اجرای یک درس external با enrollment واقعی.
3. تکمیل بازی و بررسی رکورد `stp_play_sessions`.
4. تکرار همان request با همان idempotency key.
5. تأیید مربی و بررسی Garden و پنل والد.
6. اجرای دو بازی در یک صفحه.
7. بررسی mobile، قطع اینترنت و retry.

## تصمیم ایمنی درباره دیتابیس

ادغام ۴۴ جدول به‌صورت blind انجام نشد. بدون backup واقعی، clone دیتابیس و row-level verification، حذف یا merge جدول‌ها می‌تواند داده‌های دوره‌ها و progress را از بین ببرد. این کار باید به‌عنوان مرحلهٔ بعدی با migrationهای batch، dual-read، verification و cutover انجام شود.
