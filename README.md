# کلینیک لاغری حیدری — همهٔ طرح‌ها (نسخهٔ آفلاین)

این بسته همهٔ صفحه‌های طرح را دارد و بدون اینترنت کار می‌کند.

## شروع
فایل `index.html` را در مرورگر (Chrome، Edge یا Safari) باز کنید. همهٔ صفحه‌ها به تفکیک بخش نمایش داده می‌شوند؛ روی هر کدام بزنید تا در اندازهٔ واقعی و به‌صورت تعاملی باز شود. صفحه‌های موبایل داخل قاب گوشی (`phone.html`) باز می‌شوند.

## پوشه‌ها
| پوشه / فایل | چیست |
|---|---|
| `index.html` | صفحهٔ شروع با پیش‌نمایش همهٔ صفحه‌ها |
| `phone.html` | قاب گوشی برای صفحه‌های اپ مراجع (مثلاً `phone.html#Home.dc.html`) |
| `screens/` | ۴۳ صفحهٔ آمادهٔ اجرا: اپ موبایل فاز ۱، فاز ۲، پنل مدیریت، پلن پیاده‌سازی |
| `design-source/` | فایل‌های اصلی طرح (`.dc.html`) و `canvas.json` همان‌طور که در Claude Design ساخته شده‌اند |
| `fonts/` | فونت‌های Vazirmatn و JetBrains Mono به‌صورت محلی (`fonts.css`) |
| `assets/` | لوگو، عکس کلینیک و عکس مدیر |
| `runtime/` | `preact.umd.js` و `dc-lite.js` برای اجرای آفلاین صفحه‌ها |
| `licenses/` | مجوز فونت‌ها (SIL OFL) و Preact (MIT) |

## نام صفحه‌ها
- **اپ مراجع (فاز ۱):** Main، LoginCode، NewUser، Home، LogChoose، LogPhoto، LogManual، Push، Messages، Calendar، States، Chat، ChatClosed، Blog، Article، Profile، Expired، Renew
- **فاز ۲:** HomeP2، Phase2Spec
- **پنل مدیریت:** AdminLogin، AdminDash، AUserNew، AUserInBody، AUserActivate، APrograms، ALogging، AExpired، AUserProfile، AChat، AAutoMsg، AAutoMsgEdit، ADiets، APackages، ASettings، AArticles، AArticleEdit، AStaff، AStaffNew
- **پلن پیاده‌سازی:** ImplPlan (مراحل ساخت)، PlanDB (دیتابیس کامل)، PlanFlows (منطق، فرمول‌ها و هوش مصنوعی)، PlanAPI (API، دسترسی‌ها و امنیت)

## حالت‌های نمایشی
- `phone.html#Home.dc.html?scenario=near` و `?scenario=over`: عقربهٔ کالری نزدیک یا رد شدن از سقف
- `phone.html#Chat.dc.html?closed=true`: چت بسته‌شده توسط مدیر

## نکته‌ها
- داده‌ها نمونه‌اند (اسم‌ها، قیمت‌ها، شماره‌ها، کلیدهای API). هیچ‌چیز به سروری فرستاده نمی‌شود.
- این‌ها طرح تعاملی‌اند، نه برنامهٔ نهایی؛ برای ساخت واقعی، صفحه‌های پلن (ImplPlan و بعدی‌ها) را ببینید.
- برای ویرایش دوباره در Claude Design از پوشهٔ `design-source/` استفاده کنید.
