<div align="center">

# Codex Web

**واجهة متصفح عصرية لأداة OpenAI Codex CLI، مكتوبة بلغة PHP.**
شغّلها من Termux (أو من أي حاسوب) واستخدم Codex من متصفح هاتفك، مع دعم كامل للعربية والكتابة من اليمين إلى اليسار.

[English](README.md) · [العربية](README.ar.md)

[![تابع @medou.20 على إنستغرام](https://img.shields.io/badge/Instagram-@medou.20-E4405F?style=for-the-badge&logo=instagram&logoColor=white)](https://www.instagram.com/medou.20)

![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![Platforms](https://img.shields.io/badge/Termux%20%C2%B7%20Linux%20%C2%B7%20macOS%20%C2%B7%20Windows-informational)
![License MIT](https://img.shields.io/badge/license-MIT-green)

<img src="docs/mobile-ar-empty.png" alt="Codex Web على الهاتف بالعربية والوضع الداكن" width="260"> &nbsp;
<img src="docs/mobile-ar-chat.png" alt="إجابة مكتملة فيها كود وجدول واقتباس" width="260">

<img src="docs/desktop-dark.png" alt="Codex Web على الحاسوب بالوضع الداكن" width="720">

</div>

> **لماذا هذا المشروع؟** أداة Codex CLI تعمل داخل Termux، لكن الطرفية هناك تعرض العربية (وكل اللغات التي تُكتب من اليمين لليسار) بشكل سيّئ. يشغّل Codex Web خادماً محلياً صغيراً من Termux، فتتحدث مع Codex من المتصفح حيث يظهر النص والكود والمرفقات بشكل صحيح.

> Codex Web مشروع مجتمعي مستقل، وليس تابعاً لشركة OpenAI ولا برعايتها. هو يشغّل أداة `codex` الرسمية التي تثبّتها أنت بنفسك.

---

## المميزات

- **واجهة محادثة بإحساس التطبيق**: وضع داكن أو فاتح أو تلقائي، حركات سلسة، قائمة جانبية منزلقة على الهاتف وشريط جانبي على الحاسوب، ويمكن إضافتها إلى الشاشة الرئيسية.
- **تقدّم مباشر أثناء عمل Codex**: كل خطوة (ملخص التفكير، أمر الطرفية، تعديل ملف، بحث ويب، استدعاء MCP، خطة) تظهر لحظة حدوثها، والردود تُعرض تدريجياً.
- **زر إيقاف**: ينهي التشغيل ويقتل كل ما بدأه Codex من عمليات فرعية.
- **إرفاق الصور والملفات**: بالاختيار أو السحب والإفلات أو اللصق. الصور تُمرَّر إلى Codex عبر `-i`، والملفات الأخرى يُذكر مسارها في الرسالة ليقرأها Codex.
- **محادثات تتابع**: كل محادثة تستأنف نفس خيط Codex، فتحتفظ الأسئلة اللاحقة بالسياق.
- **تتحمل انقطاع الاتصال**: التشغيل يجري في عملية خلفية؛ إذا أُعيد تحميل الصفحة أو نام الهاتف تعيد الواجهة الاتصال وتلحق بما فاتها.
- **إعدادات لكل محادثة**: النموذج، مستوى التفكير، وضع العزل (sandbox)، ومجلد العمل مع منتقي مجلدات مدمج.
- **دعم حقيقي للعربية (RTL)**: واجهة بالعربية والإنجليزية جاهزة (ويمكن إضافة لغات بملف JSON واحد)، ونصوص مختلطة الاتجاه وقوائم وكود تُعرض بشكل صحيح.
- **خاص افتراضياً**: يستمع على `127.0.0.1` فقط، مع تسجيل دخول اختياري بتوكن عند فتحه على شبكتك.
- **بلا بناء ولا قاعدة بيانات ولا Composer**: PHP 8.1+ وجافاسكربت عادية فقط.

## التثبيت

اختر نظامك. سكربت التثبيت يثبّت PHP وGit وNode.js وأداة Codex إن كانت ناقصة، ثم ينزّل Codex Web ويضيف الأمر `codex-web`.

> استبدل `YOUR_GITHUB_USERNAME` باسم حساب GitHub الذي يستضيف هذا المستودع.

### Termux (أندرويد)

ثبّت Termux من [F-Droid](https://f-droid.org/packages/com.termux/) (نسخة متجر Play قديمة)، ثم:

```sh
curl -fsSL https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.sh | bash
```

شغّله وافتح العنوان الذي يظهر في متصفح هاتفك:

```sh
codex-web
```

<details>
<summary>تثبيت يدوي على Termux</summary>

```sh
pkg update
pkg install -y git php nodejs
npm install -g @openai/codex
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git ~/codex-web
ln -sf ~/codex-web/bin/codex-web "$PREFIX/bin/codex-web"
codex login
codex-web
```

</details>

### لينكس وماك

```sh
curl -fsSL https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.sh | bash
codex-web
```

يستخدم السكربت `apt` أو `dnf` أو `pacman` أو `apk` أو `zypper` أو Homebrew لتثبيت ما ينقص. أضف `--no-deps` لتخطي ذلك، أو `--no-codex` إن كان Codex مثبتاً. تأكد أن `~/.local/bin` ضمن `PATH`.

### ويندوز (PowerShell)

```powershell
irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex
```

### ويندوز (CMD)

```bat
powershell -NoProfile -ExecutionPolicy Bypass -Command "irm https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/codex-web/main/install.ps1 | iex"
```

ثم افتح نافذة طرفية **جديدة** (CMD أو PowerShell) واكتب:

```bat
codex-web
```

<details>
<summary>تثبيت يدوي على ويندوز، CMD</summary>

```bat
winget install --id Git.Git -e
winget install --id PHP.PHP.8.4 -e
winget install --id OpenJS.NodeJS.LTS -e
rem أغلق هذه النافذة وافتح نافذة جديدة، ثم:
npm install -g @openai/codex
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git "%USERPROFILE%\codex-web"
cd /d "%USERPROFILE%\codex-web"
php bin\codex-web.php
```

لتشغيل `codex-web` من أي مكان في CMD استخدم سكربت التثبيت أعلاه (يضيف مجلد `bin` إلى PATH)، أو استدعِ `"%USERPROFILE%\codex-web\bin\codex-web.cmd"` مباشرة.

</details>

<details>
<summary>تثبيت يدوي على ويندوز، PowerShell</summary>

```powershell
winget install --id Git.Git -e
winget install --id PHP.PHP.8.4 -e
winget install --id OpenJS.NodeJS.LTS -e
# أغلق هذه النافذة وافتح نافذة جديدة، ثم:
npm.cmd install -g '@openai/codex'
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git "$env:USERPROFILE\codex-web"
Set-Location "$env:USERPROFILE\codex-web"
php bin\codex-web.php

# اختياري: أضف الأمر إلى PATH للنوافذ القادمة
$bin = "$env:USERPROFILE\codex-web\bin"
[Environment]::SetEnvironmentVariable('Path', [Environment]::GetEnvironmentVariable('Path','User') + ";$bin", 'User')
```

</details>

> **ملاحظة حول ويندوز.** مشغّل ويندوز وسكربت تثبيته لم يجرّبهما المؤلف على جهاز حقيقي، فاعتبرهما "أفضل جهد" وأبلغ عن أي مشكلة. كما أن دعم Codex نفسه لويندوز الأصلي تجريبي؛ إن واجهت مشاكل ثبّت [WSL](https://learn.microsoft.com/windows/wsl/install) (أوبونتو) واتبع تعليمات لينكس داخله. وعلى ويندوز يعمل خادم PHP المدمج بعامل واحد، لذلك تعتمد الواجهة على الاستعلام الدوري (polling) بدل Server-Sent Events؛ تبقى تعمل لكن التحديثات أقل فورية قليلاً.

### من نسخة منزّلة (zip أو git clone)

```sh
git clone https://github.com/YOUR_GITHUB_USERNAME/codex-web.git
cd codex-web
bash install.sh          # Termux أو لينكس أو ماك
# أو شغّله مباشرة دون تثبيت:
php bin/codex-web.php
```

### أول تشغيل

1. سجّل الدخول إلى Codex مرة واحدة: `codex login` (أو اضبط مفتاح API كما توضّح وثائق Codex CLI).
2. افحص كل شيء: `codex-web doctor`
3. شغّل: `codex-web` ثم افتح **http://127.0.0.1:8765**

على الهاتف افتح الصفحة في Chrome واختر *إضافة إلى الشاشة الرئيسية* لتحصل على أيقونة تشبه التطبيق.

## الاستخدام

```text
codex-web [start] [options]     تشغيل الواجهة (الافتراضي)
codex-web doctor                فحص PHP وCodex ومجلد البيانات
codex-web token [--new]         عرض التوكن المحفوظ أو تدويره
codex-web update                التحديث لآخر إصدار (git pull)
codex-web help | version
```

| الخيار | المعنى |
| --- | --- |
| `--host <addr>` | العنوان الذي يستمع عليه. الافتراضي `127.0.0.1`. |
| `-p, --port <n>` | المنفذ. الافتراضي `8765`. |
| `--lan` | الاستماع على كل الواجهات (`0.0.0.0`). التوكن مطلوب ويُولَّد تلقائياً. |
| `--token <secret>` | اشتراط هذا التوكن. افتح `http://host:port/?token=<secret>` مرة واحدة لتسجيل الدخول. |
| `--cwd <dir>` | مجلد العمل الافتراضي للمحادثات الجديدة. |
| `--sandbox <mode>` | `read-only` أو `workspace-write` أو `danger-full-access`. |
| `--codex <path>` | مسار ملف `codex` التنفيذي. |
| `--workers <n>` | عدد عمّال خادم PHP. الافتراضي `8` (يُتجاهل على ويندوز). |
| `--open` | فتح المتصفح بعد التشغيل. |
| `-q, --quiet` | عدم طباعة اللافتة. |
| `--verbose` | عرض سجل طلبات الخادم في الطرفية بدل ملف السجل. |

أمثلة:

```sh
codex-web --cwd ~/projects --sandbox workspace-write
codex-web --lan                    # للوصول من جهاز آخر على شبكة الواي فاي
codex-web --port 9000 --open
```

PowerShell: `$env:CODEX_WEB_PORT = 9000; codex-web` · CMD: `set CODEX_WEB_PORT=9000 && codex-web`

### الاستخدام من جهاز آخر

الأمر `codex-web --lan` يطبع عنوان `Network` وفيه التوكن. أي شخص يملك هذا التوكن يستطيع تشغيل أوامر على جهازك عبر Codex، فافعل ذلك فقط على شبكة تثق بها. وللوصول عبر الإنترنت استخدم VPN مثل Tailscale أو WireGuard بدل فتح المنفذ مباشرة.

### إبقاؤه يعمل على أندرويد

يأخذ المشغّل قفل التنبيه (wake lock) في Termux ما دام الخادم يعمل. إن أوقف أندرويد Termux في الخلفية رغم ذلك، عطّل توفير البطارية لـ Termux وأبقِ إشعاره ظاهراً.

### العزل (sandbox) على Termux

يعتمد عزل Codex على ميزات في لينكس لا يسمح بها أندرويد دائماً. إن فشلت الأوامر بأخطاء عزل، افتح *الإعدادات* في الواجهة واختر **وصول كامل**، أو شغّل بالخيار `--sandbox danger-full-access`. الوصول الكامل يتيح لـ Codex تنفيذ أي أمر دون قيود، فاستخدمه فقط مع مشاريع ورسائل تثق بها.

## الإعدادات

يمكن ضبط كل شيء بمتغيرات البيئة أو بملف `.env` في مجلد المشروع (انظر [`.env.example`](.env.example)). خيارات سطر الأوامر أقوى من البيئة، والبيئة أقوى من `.env`.

| المتغير | الافتراضي | الغرض |
| --- | --- | --- |
| `CODEX_WEB_HOST` | `127.0.0.1` | عنوان الاستماع |
| `CODEX_WEB_PORT` | `8765` | المنفذ |
| `CODEX_WEB_TOKEN` | فارغ | توكن الدخول (يُولَّد تلقائياً عند الاستماع على غير loopback) |
| `CODEX_WEB_ALLOWED_HOSTS` | فارغ | أسماء `Host` إضافية مقبولة، للوكلاء العكسية |
| `CODEX_BIN` | `codex` | ملف Codex التنفيذي |
| `CODEX_WEB_CWD` | مجلد المنزل | مجلد العمل الافتراضي |
| `CODEX_WEB_SANDBOX` | `workspace-write` | وضع العزل الافتراضي |
| `CODEX_WEB_MODEL` | فارغ | النموذج الافتراضي (فارغ = افتراضي Codex) |
| `CODEX_WEB_EXTRA_ARGS` | فارغ | وسائط إضافية لكل استدعاء `codex exec` |
| `CODEX_WEB_MAX_SECONDS` | `0` | إيقاف التشغيل بعد هذا العدد من الثواني (0 = بلا حد) |
| `CODEX_WEB_MAX_UPLOAD_MB` | `50` | أكبر حجم للرفع |
| `CODEX_WEB_LANG` | `auto` | `auto` أو `en` أو `ar` أو أي ملف في `lang/` |
| `CODEX_WEB_TITLE` | `Codex Web` | الاسم الظاهر في الواجهة |
| `CODEX_WEB_HOME` | `~/.codex-web` | مكان المحادثات والتشغيلات والمرفقات |
| `CODEX_WEB_HIDE_CREDIT` | غير مضبوط | اجعله `1` لإخفاء شارة المؤلف |
| `PHP_CLI_SERVER_WORKERS` | `8` | عدد عمّال الخادم المتوازين (ليس على ويندوز) |

**إضافة لغة:** انسخ `lang/en.json` إلى `lang/<code>.json`، ترجم القيم، واضبط `_meta.name` و`_meta.dir` (`ltr` أو `rtl`). ستظهر في *الإعدادات ← اللغة*.

## كيف يعمل

```text
Browser  ──HTTP/SSE──▶  php -S (public/index.php)  ──spawns──▶  bin/worker.php  ──▶  codex exec --json
   ▲                          │                                        │
   └──── events (resumable) ◀─┴──────  data/runs/<id>/events.jsonl ◀───┘
```

- إرسال رسالة ينشئ *تشغيلاً* (run). عملية خلفية منفصلة تبدأ `codex exec --json` (أو `codex exec resume <thread>` للرسائل اللاحقة)، وتقرأ ناتجها JSONL وتضيف أحداثاً مرقّمة إلى ملف.
- تتابع الصفحة ذلك الملف عبر Server-Sent Events، أو بالاستعلام الدوري عندما لا يستطيع الخادم خدمة طلبات متوازية. ولأن الأحداث محفوظة على القرص فإن إعادة التحميل أو انقطاع الاتصال تستأنف من آخر حدث رأته الصفحة.
- زر *إيقاف* يكتب علَماً تفحصه العملية الخلفية، ثم تنهي Codex وكل عملية فرعية بدأها.
- كل شيء يُخزَّن كملفات JSON عادية تحت `CODEX_WEB_HOME`، بكتابة ذرّية وقفل.

### عن "البث المباشر"

الأمر `codex exec --json` يُبلغ عن **عناصر كاملة** (أمر انتهى، رسالة اكتملت، تعديل ملف) وليس عن رموز مفردة. لذلك يعرض Codex Web كل خطوة لحظة إبلاغ Codex بها، ويكشف نص الرسالة تدريجياً، لكنه لا يستطيع عرض الرد كلمة بكلمة قبل أن ينتجه Codex.

## الأمان

- الخادم يستمع على `127.0.0.1` افتراضياً. لا تصل إليه أجهزة أخرى ما لم تستخدم `--lan` أو `--host`.
- تُفحص الطلبات مقابل قائمة أسماء `Host` المسموحة (حماية من DNS rebinding). عناوين IP و`localhost` مقبولة دائماً.
- كل طلب كتابة يحتاج ترويسة خاصة و`Origin` مطابقاً؛ الطلبات القادمة من مواقع أخرى تُرفض.
- تسجيل الدخول بالتوكن (اختياري) يستخدم مقارنة ثابتة الزمن، وكوكي `SameSite=Strict` من نوع HttpOnly، وتأخيراً بعد المحاولات الخاطئة.
- سياسة Content-Security-Policy صارمة بلا سكربتات داخلية، وكل المعرّفات يُتحقق منها.
- **المستخدم المسجَّل يستطيع جعل Codex ينفّذ أوامر بصلاحياتك.** هذا هو هدف الأداة، فتعامل مع التوكن كأنه كلمة مرور.

## حل المشاكل

| المشكلة | ماذا تجرّب |
| --- | --- |
| `codex-web: command not found` | افتح طرفية جديدة. على لينكس تأكد أن `~/.local/bin` ضمن `PATH`. على ويندوز السكربت يضيف `bin` إلى PATH للمستخدم. |
| "Codex CLI was not found" | نفّذ `npm install -g @openai/codex` ثم `codex-web doctor`. استخدم `CODEX_BIN` إن كان في مكان غير معتاد. |
| Codex يطلب تسجيل الدخول | نفّذ `codex login` في طرفية ثم أعد المحاولة. |
| المنفذ مستخدم | `codex-web --port 8766` أو أوقف النسخة الأخرى. |
| الصفحة تفتح لكن لا شيء يتحدّث | شغّل `codex-web doctor`. على ويندوز تستخدم الواجهة polling؛ تأكد أن لا وكيل يخزّن `/api/events` مؤقتاً. |
| الأوامر تفشل بأخطاء العزل على أندرويد | استخدم *وصول كامل* (انظر أعلاه). |
| "Unexpected Host header" | أضف الاسم الذي تستعمله إلى `CODEX_WEB_ALLOWED_HOSTS`. |
| أي شيء آخر | سجل الخادم في `~/.codex-web/server.log` (أو شغّل مع `--verbose`)، ولكل تشغيل ملف `worker.log` في `~/.codex-web/runs/<id>/`. |

## التطوير

```sh
php bin/codex-web.php --verbose          # من نسخة المصدر
CODEX_BIN=tests/mock-codex.php php bin/codex-web.php
php tests/smoke.php                      # اختبار شامل مقابل البديل (لينكس وماك وTermux)
```

الملف `tests/mock-codex.php` بديل لأداة Codex يتكلم نفس بروتوكول JSONL، فتستطيع تطوير الواجهة دون حساب. اكتب `slow` في الرسالة لأمر طويل، أو `fail` لجولة فاشلة، أو `long` لإجابة Markdown طويلة.

هيكل المشروع: `src/` (الواجهة الخلفية PHP)، `views/` (قوالب HTML)، `public/` (الموجّه وCSS ووحدات ES والأيقونات)، `lang/` (الترجمات)، `bin/` (المشغّل والعامل).

## المؤلف

صنعه **medou.20**. تعال سلّم عليّ في إنستغرام: **[instagram.com/medou.20](https://www.instagram.com/medou.20)**

تظهر في الواجهة شارة صغيرة تربط بذلك الحساب؛ اضبط `CODEX_WEB_HIDE_CREDIT=1` إن فضّلت إخفاءها. ولعرض شعار إنستغرام الرسمي داخل الشارة، نزّل ملف SVG للشعار من الموارد الرسمية لإنستغرام واحفظه باسم `public/assets/icons/instagram.svg`، وسيُلتقط تلقائياً.

## الرخصة

[MIT](LICENSE)
