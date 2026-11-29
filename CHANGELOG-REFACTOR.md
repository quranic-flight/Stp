# Refactor changelog

## فاز آماده‌سازی دارایی‌های درس طلایی

- ده تصویر صحنهٔ بازی نمونه در مسیر رسمی `games/hamrah-mahdi/assets/skills/skill_01/images/` ثبت شد.
- تطبیق نام تصاویر با نگاشت صحنه‌های HTML بررسی شد.
- گزارش ارزیابی تصاویر و برنامهٔ بازتولید صوت در `docs/GOLDEN-LESSON-ASSET-REVIEW.md` ثبت شد.
- فایل‌های صوتی قبلی عمداً جایگزین نشدند؛ متن و صدای نهایی باید پیش از تولید مجدد تأیید شوند.

## فاز قرارداد تجربه و backlog محصول

- مسیر رسمی دانش‌آموز، والد، مربی، تولیدکننده، ناظر، مدیر فنی و مدیر مدرسه/مسجد در `docs/ROLE-JOURNEYS.md` ثبت شد.
- فرهنگ واژگان فارسی رابط و الگوی پیام‌های قابل اقدام در `docs/UI-GLOSSARY-fa.md` اضافه شد.
- backlog اولویت‌بندی‌شدهٔ اصلاحات پیش از staging و پس از پایلوت در `docs/UX-PRODUCT-BACKLOG.md` ثبت شد.
- این فاز فقط مستندسازی و تعیین قرارداد تجربه است و منطق اجرایی افزونه را تغییر نمی‌دهد.

## فاز مرکز کنترل مدیر

- داشبورد مدیر اکنون یک «مرکز کنترل امروز» دارد که تعداد تولیدکنندگان، ناظران، دوره‌های منتظر بازبینی، نسخه‌های درس منتظر بازبینی و درخواست‌های برداشت را یکجا نشان می‌دهد.
- وضعیت سلامت پایلوت از همان داشبورد قابل مشاهده است و در صورت وجود مشکل، کارت هشدار به صفحهٔ تشخیص سلامت پیوند می‌خورد.
- شمارش نقش‌های دانش‌آموز و مربی بر اساس پیشوند واقعی جدول سایت انجام می‌شود تا در نصب‌هایی با پیشوند سفارشی، آمار اشتباه نمایش داده نشود.
- این تغییر فقط خواندنی است و هیچ جدول، داده یا گردش‌کار جدیدی ایجاد نمی‌کند.

## فاز دادهٔ نمونهٔ نقش‌ها و صف بازبینی

- ابزار دادهٔ نمونهٔ پایلوت اکنون حساب‌های کنترل‌شدهٔ تولیدکننده و ناظر را نیز می‌سازد.
- یک دوره و یک درس با وضعیت «منتظر بازبینی» برای آزمون دستی ارتباط تولیدکننده و ناظر ایجاد می‌شود.
- آزمون سریع، دسترسی نقش‌ها و باقی‌ماندن محتوای نمونه در صف بازبینی را کنترل می‌کند.
- پاک‌سازی با همان نشانهٔ اجرای نمونه، حساب‌ها، دورهٔ بازبینی و درس بازبینی را نیز حذف می‌کند.

## Pilot trust slice — profile, consent and enrollment gate

- Added `STP_Student_Profile` as the single service for birth date, derived age, gender and parent-consent status.
- Added REST routes and Bricks-independent shortcodes for the student profile and parent consent.
- Centralized the restricted-course age/gender gate across marketplace, admin and AJAX enrollment paths.
- Removed `userName` from the game configuration and disabled the recording URL until parent consent is granted.
- Added a server-side consent guard to play-session recording; direct forged requests cannot bypass the host gate.
- Added `tests/test-student-profile-contract.py`. This is a static contract test; WordPress/MySQL staging tests remain required.

## Pilot game loop — result status, retry and report card

- Added a host-side status region to `[stp_game]` with pending, success, duplicate and failure states.
- Added retry using the exact same payload and idempotency key, preventing duplicate play sessions after a network failure.
- Added a direct report-card link after successful or duplicate recording.
- Documented the retry and `code=duplicate` behavior in the game contract.

## Pilot evidence view — readable game evidence in reports

- Extended `STP_Reflection_DB::lesson_report()` with the latest session completion, duration, event count and game pledge.
- Added a parent/coach/student-facing evidence card without exposing raw payloads or turning scores into an ethical ranking.
- Kept the existing privacy and class-report settings for written reflections unchanged.

## Phase 3 — pilot health and staging acceptance

- Added the read-only `STP_Pilot_Health` report for database/schema readiness, approved game packages, external lesson links, completed sessions, pending reviews and pledges.
- Registered the report at `admin.php?page=stp-pilot-health` under the manager's specialist tools.
- The report does not migrate, repair or write any application data; it is intended as a preflight check before the 21-lesson pilot.
- Extended the report with read-only content integrity checks: approved manifest identity, safe entry path, entry-file existence, lesson-to-package links and approval status.

## Phase 3 — controlled 21-lesson fixture and smoke test

- Added the staging-only `STP_Pilot_Fixture` tool with an isolated marker, deterministic 21-lesson course, student/parent/coach accounts, parent relationship, profile and consent.
- Added a real service-level smoke test for enrollment idempotency, lesson access, `STP_Play_Session::record()` and the shared lesson report.
- Added marker-safe purge for fixture-owned users and related enrollment, progress, reflection, play-session, pledge and report-event rows.

## Baseline

Imported the uploaded plugin without changing application files. This commit is the rollback point for the refactor.

## P0 — بازی خارجی و یکپارچگی ثبت نتیجه

- یکپارچه‌سازی مسیر خارجی با `POST /wp-json/stp/v2/play-session`.
- اصلاح انتخاب container برای پشتیبانی از چند بازی در یک صفحه.
- افزودن `session.completed`, مدت اجرا و `idempotency_key` به payload.
- حذف `postMessage('*')` از adapterهای اصلی و اعتبارسنجی origin/source.
- ثبت نسخه package در container بازی.
- ذخیره و گزارش کلید واقعی پیمان انتخاب‌شده.
- حذف تراکنش و INSERT تکراری از ثبت جلسه بازی.
- رفع خطای syntax در Garden و بازگرداندن کتاب زندگی به کارت شهید.

## P1 — مرزهای هسته و کنترل اجرای package

- افزودن `[stp_garden]` و `[stp_parent_panel]` بدون نیاز به Bricks.
- مستندسازی قرارداد بازی خارجی و shortcodeهای مستقل.
- الزام اتصال `lesson_id` به package approved و بررسی enrollment پیش از نمایش بازی.
- استفاده از `entry` و `base_path` ذخیره‌شده و تأییدشده package.
- حذف ستون‌های تکراری `lessons` از تعریف schema پایه برای جلوگیری از drift در dbDelta.
