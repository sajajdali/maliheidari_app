<?php

namespace App\Domain\Care\Services;

use App\Domain\Billing\Models\Setting;

/**
 * All follow-up options live in one setting row ("care.config"), merged over these defaults.
 * The manager edits them in Panel › Settings › پیگیری مراجع; texts are drafts the clinic can rewrite.
 */
class CareSettings
{
    public const KEY = 'care.config';

    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'enabled' => [
                'log_meals' => true,
                'water' => true,
                'walk' => true,
                'day_report' => true,
                'aftercare' => true,
                'checkin' => true,
                'day40' => true,
                'session_reminder' => true,
            ],
            'water' => ['start' => '08:00', 'end' => '22:00', 'every_hours' => 2, 'target' => 8],
            'walk' => ['remind_at' => '17:00', 'ask_at' => '21:00', 'minutes' => 30],
            'log_meals_times' => ['14:30', '21:30'],
            'day_report_at' => '22:30',
            'veg_target_g' => 300,
            'checkin' => ['every_days' => 14, 'at' => '11:00'],
            'day40' => ['day' => 40, 'window_days' => 5, 'at' => '10:00'],
            'session_reminder_at' => '18:00',
            'areas' => [
                ['key' => 'waist', 'label' => 'دور کمر'],
                ['key' => 'abdomen', 'label' => 'دور شکم'],
                ['key' => 'hips', 'label' => 'دور باسن'],
                ['key' => 'thigh', 'label' => 'دور ران'],
                ['key' => 'arm', 'label' => 'دور بازو'],
                ['key' => 'chest', 'label' => 'دور سینه'],
                ['key' => 'chin', 'label' => 'غبغب'],
            ],
            'treatments' => ['کرایولیپولیز', 'لیزر لیپولیز', 'کویتیشن', 'آراف (RF)', 'اندرمولوژی', 'ارزیابی و InBody'],
            'banner' => [
                'title' => 'فرم بهتر، زندگی بهتر',
                'subtitle' => 'با برنامهٔ اختصاصی کلینیک حیدری، قدم‌به‌قدم به اندام سالم‌تر برس.',
                'cta' => 'آموزش‌ها و نکته‌ها',
                'url' => '/blog',
            ],
            'texts' => [
                'aftercare_title' => 'مراقبت‌های بعد از جلسهٔ دستگاه',
                'aftercare_body' => "{نام} عزیز، جلسهٔ امروزت انجام شد. برای بهترین نتیجه این‌ها را رعایت کن:\n"
                    ."۱. روزانه دست‌کم ۸ لیوان آب بنوش؛ آب به دفع چربی کمک می‌کند.\n"
                    ."۲. تا ۲ هفته، روزی ۲ بار و هر بار ۵ دقیقه ناحیهٔ درمان را آرام ماساژ بده.\n"
                    ."۳. هر روز دست‌کم ۳۰ دقیقه پیاده‌روی کن.\n"
                    ."۴. قند، شکر، نوشابه، فست‌فود و غذای شور را کم کن.\n"
                    ."۵. قرمزی، کرختی، سوزن‌سوزن شدن یا کبودی خفیف ناحیه تا چند روز طبیعی است.\n"
                    ."۶. اگر درد شدید، تورم زیاد یا تغییر رنگ غیرعادی دیدی، همان روز به کلینیک خبر بده.\n"
                    .'نتیجهٔ نهایی معمولاً از هفتهٔ ۴ تا ۸ دیده می‌شود؛ صبور باش و برنامه را دنبال کن 🌿',
                'checkin_title' => 'حالت چطوره؟',
                'checkin_body' => '{نام} جان، {روز} روز از شروع برنامه‌ات گذشته. حالت چطوره؟ با یک لمس به ما بگو.',
                'day40_title' => 'وقت ارزیابی و جلسهٔ بعدی',
                'day40_body' => '{نام} عزیز، امروز روز {روز} برنامه‌ات است. لطفاً از امروز تا {مهلت} روز آینده برای ارزیابی (InBody و اندازه‌ها) و جلسهٔ بعدی به کلینیک بیا. برای هماهنگی همین‌جا پیام بده.',
                'water_title' => 'آب یادت نره 💧',
                'water_body' => '{نام} جان، الان یک لیوان آب بنوش. تا الان {لیوان} از {هدف} لیوان.',
                'walk_title' => 'وقت پیاده‌روی 🚶‍♀️',
                'walk_body' => 'امروز دست‌کم {دقیقه} دقیقه پیاده‌روی کن؛ آخر شب توی اپ تیکش را بزن.',
                'walk_ask_title' => 'امروز پیاده‌روی کردی؟',
                'walk_ask_body' => 'با یک لمس توی اپ ثبت کن که امروز پیاده‌روی کردی یا نه.',
                'log_meals_title' => 'غذاهاتو وارد کن 🍽',
                'log_meals_body' => '{نام} جان، {وعده} امروز هنوز ثبت نشده. یک عکس از بشقابت کافیه.',
                'session_title' => 'یادآوری جلسهٔ فردا',
                'session_body' => '{نام} عزیز، فردا {تاریخ} ساعت {ساعت} جلسهٔ {درمان} داری. منتظرت هستیم.',
            ],
        ];
    }

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $saved = Setting::getValue(self::KEY, []);

        return self::$cache = self::merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function get(string $path, mixed $default = null): mixed
    {
        return data_get(self::all(), $path, $default);
    }

    public static function enabled(string $feature): bool
    {
        return (bool) self::get("enabled.$feature", false);
    }

    public static function text(string $key, array $vars = []): string
    {
        return strtr((string) self::get("texts.$key", ''), $vars);
    }

    /** @return array<string,string> key => label */
    public static function areaLabels(): array
    {
        $out = [];
        foreach ((array) self::get('areas', []) as $a) {
            if (! empty($a['key'])) {
                $out[(string) $a['key']] = (string) ($a['label'] ?? $a['key']);
            }
        }

        return $out;
    }

    public static function save(array $config, ?int $staffId = null): array
    {
        $merged = self::merge(self::defaults(), $config);
        Setting::setValue(self::KEY, $merged, false, $staffId);
        self::$cache = null;

        return self::all();
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Deep merge for associative arrays; lists (areas, treatments, times) are replaced as a whole. */
    private static function merge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            if (! array_key_exists($k, $base)) {
                continue; // ignore unknown keys
            }
            if (is_array($v) && is_array($base[$k]) && ! array_is_list($base[$k])) {
                $base[$k] = self::merge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }

        return $base;
    }
}
