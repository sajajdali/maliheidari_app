<?php

namespace Database\Seeders;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\ClientFormField;
use App\Domain\Clients\Models\Question;
use App\Domain\Content\Models\ArticleCategory;
use App\Domain\Logging\Models\FoodCatalog;
use App\Domain\Messaging\Models\AutoRule;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\DietTemplateMeal;
use App\Domain\Programs\Models\MealType;
use App\Domain\Programs\Models\Package;
use Illuminate\Database\Seeder;

class CoreCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSettings();
        $this->seedFormFields();
        $this->seedMealTypesAndTemplates();
        $this->seedPackages();
        $this->seedQuestions();
        $this->seedSmsTemplatesAndAutoRules();
        $this->seedArticleCategories();
        $this->seedFoodCatalog();
    }

    private function seedSettings(): void
    {
        $defaults = [
            'clinic.name' => 'Heidari Diet',
            'clinic.phone' => '021-88776655',
            'clinic.phone_mobile' => '09120000001',
            'clinic.whatsapp' => '09120000001',
            'clinic.address' => 'تهران، سعادت‌آباد، بلوار فرهنگ، ساختمان پزشکان حیدری، طبقه ۳',
            'clinic.instagram' => '@heidari.clinic',
            'clinic.hours' => 'شنبه تا چهارشنبه ۹ تا ۲۰ — پنج‌شنبه ۹ تا ۱۴',
            'app.yellow_threshold_pct' => 85,
            'ai.provider' => 'openai',
            'ai.base_url' => 'https://api.openai.com/v1',
            'ai.model_food' => 'gpt-4.1-mini',
            'ai.model_inbody' => 'gpt-4.1-mini',
            'ai.socks_enabled' => false,
            'ai.socks_host' => '',
            'ai.socks_port' => null,
            'ai.socks_username' => '',
            'sms.provider' => 'shsms',
            'sms.endpoint' => 'https://shsms.ir/api/v1/sendms',
            'sms.text_template' => 'generic-text',
            'sms.otp_template' => 'app-otp',
            'sms.sandbox' => true,
            'sms.unit_cost_toman' => 120,
            'sms.daily_cap' => 3,
            'sms.window_from' => '08:00',
            'sms.window_to' => '22:00',
        ];

        foreach ($defaults as $k => $v) {
            if (Setting::where('key', $k)->doesntExist()) {
                Setting::setValue($k, $v);
            }
        }
    }

    private function seedFormFields(): void
    {
        $fields = [
            ['field_key' => 'email', 'label' => 'ایمیل', 'is_visible' => true, 'is_required' => false, 'position' => 1],
            ['field_key' => 'national_id', 'label' => 'کد ملی', 'is_visible' => true, 'is_required' => false, 'position' => 2],
            ['field_key' => 'city', 'label' => 'شهر محل سکونت', 'is_visible' => true, 'is_required' => false, 'position' => 3],
            ['field_key' => 'job', 'label' => 'شغل', 'is_visible' => true, 'is_required' => false, 'position' => 4],
            ['field_key' => 'referrer', 'label' => 'معرف / نحوه آشنایی', 'is_visible' => true, 'is_required' => false, 'position' => 5],
        ];

        foreach ($fields as $f) {
            ClientFormField::firstOrCreate(['field_key' => $f['field_key']], $f);
        }
    }

    private function seedMealTypesAndTemplates(): void
    {
        $mealTypesData = [
            ['slug' => 'breakfast', 'name' => 'صبحانه', 'window_start' => '07:00', 'window_end' => '10:30', 'remind_after_min' => 30, 'position' => 1],
            ['slug' => 'morning_snack', 'name' => 'میان‌وعده صبح', 'window_start' => '10:30', 'window_end' => '12:30', 'remind_after_min' => 30, 'position' => 2],
            ['slug' => 'lunch', 'name' => 'ناهار', 'window_start' => '12:30', 'window_end' => '15:30', 'remind_after_min' => 45, 'position' => 3],
            ['slug' => 'evening_snack', 'name' => 'عصرانه', 'window_start' => '16:00', 'window_end' => '18:30', 'remind_after_min' => 30, 'position' => 4],
            ['slug' => 'dinner', 'name' => 'شام', 'window_start' => '19:00', 'window_end' => '21:30', 'remind_after_min' => 45, 'position' => 5],
            ['slug' => 'pre_workout', 'name' => 'قبل تمرین', 'window_start' => '15:30', 'window_end' => '17:30', 'remind_after_min' => 30, 'position' => 6],
            ['slug' => 'post_workout', 'name' => 'بعد تمرین', 'window_start' => '18:00', 'window_end' => '20:00', 'remind_after_min' => 30, 'position' => 7],
        ];

        $mt = [];
        foreach ($mealTypesData as $m) {
            $mt[$m['slug']] = MealType::firstOrCreate(['slug' => $m['slug']], $m);
        }

        $templates = [
            [
                'name' => 'متعادل ۵ وعده (کلاسیک کلینیک)',
                'description' => 'الگوی استاندارد کاهش وزن اصولی با ۳ وعده اصلی و ۲ میان‌وعده برای کنترل اشتها',
                'is_high_protein' => false,
                'meals' => [
                    ['slug' => 'breakfast', 'pct' => 25],
                    ['slug' => 'morning_snack', 'pct' => 10],
                    ['slug' => 'lunch', 'pct' => 30],
                    ['slug' => 'evening_snack', 'pct' => 10],
                    ['slug' => 'dinner', 'pct' => 25],
                ],
            ],
            [
                'name' => 'کلاسیک ۳ وعده بدون میان‌وعده',
                'description' => 'مناسب افراد پرمشغله که کالری روزانه را در سه وعده کامل میل می‌کنند',
                'is_high_protein' => false,
                'meals' => [
                    ['slug' => 'breakfast', 'pct' => 30],
                    ['slug' => 'lunch', 'pct' => 40],
                    ['slug' => 'dinner', 'pct' => 30],
                ],
            ],
            [
                'name' => 'فستینگ ۱۶:۸ (ناهار، عصرانه، شام)',
                'description' => 'پنجره تغذیه ۸ ساعته برای بهبود حساسیت به انسولین و کنترل وزن',
                'is_high_protein' => false,
                'meals' => [
                    ['slug' => 'lunch', 'pct' => 45],
                    ['slug' => 'evening_snack', 'pct' => 15],
                    ['slug' => 'dinner', 'pct' => 40],
                ],
            ],
            [
                'name' => 'پروتئین بالا و ورزشی',
                'description' => 'طراحی شده برای حفظ و ساخت عضله با وعده‌های قبل و بعد تمرین',
                'is_high_protein' => true,
                'meals' => [
                    ['slug' => 'breakfast', 'pct' => 20],
                    ['slug' => 'lunch', 'pct' => 25],
                    ['slug' => 'pre_workout', 'pct' => 15],
                    ['slug' => 'post_workout', 'pct' => 15],
                    ['slug' => 'dinner', 'pct' => 25],
                ],
            ],
            [
                'name' => 'کم‌کربوهیدرات متعادل (۴ وعده)',
                'description' => 'مناسب کنترل قند خون و مقاومت به انسولین',
                'is_high_protein' => true,
                'meals' => [
                    ['slug' => 'breakfast', 'pct' => 25],
                    ['slug' => 'lunch', 'pct' => 35],
                    ['slug' => 'evening_snack', 'pct' => 15],
                    ['slug' => 'dinner', 'pct' => 25],
                ],
            ],
        ];

        foreach ($templates as $t) {
            $tpl = DietTemplate::firstOrCreate(
                ['name' => $t['name']],
                [
                    'description' => $t['description'],
                    'is_high_protein' => $t['is_high_protein'],
                    'is_active' => true,
                ]
            );

            if ($tpl->meals()->count() === 0) {
                foreach ($t['meals'] as $idx => $m) {
                    DietTemplateMeal::create([
                        'diet_template_id' => $tpl->id,
                        'meal_type_id' => $mt[$m['slug']]->id,
                        'position' => $idx + 1,
                        'kcal_share_pct' => $m['pct'],
                    ]);
                }
            }
        }
    }

    private function seedPackages(): void
    {
        $packages = [
            ['name' => 'دوره ۱ ماهه شروع', 'duration_value' => 1, 'duration_unit' => 'month', 'duration_days' => 30, 'price_toman' => 1450000, 'discount_price_toman' => null, 'is_popular' => false, 'show_in_renew' => true, 'note' => 'شروع هدفمند با آنالیز اینبادی و پایش روزانه وعده‌ها', 'position' => 1],
            ['name' => 'دوره ۲ ماهه تحول', 'duration_value' => 2, 'duration_unit' => 'month', 'duration_days' => 60, 'price_toman' => 2900000, 'discount_price_toman' => 2600000, 'is_popular' => true, 'show_in_renew' => true, 'note' => 'پیشنهاد کلینیک برای نتایج پایدار + تنظیم میان‌دوره', 'position' => 2],
            ['name' => 'دوره ۳ ماهه جامع', 'duration_value' => 3, 'duration_unit' => 'month', 'duration_days' => 90, 'price_toman' => 4350000, 'discount_price_toman' => 3650000, 'is_popular' => false, 'show_in_renew' => true, 'note' => 'کاهش وزن اصولی بدون بازگشت با پایش ۹۰ روزه', 'position' => 3],
            ['name' => 'دوره ۶ ماهه VIP', 'duration_value' => 6, 'duration_unit' => 'month', 'duration_days' => 180, 'price_toman' => 8700000, 'discount_price_toman' => 6800000, 'is_popular' => false, 'show_in_renew' => true, 'note' => 'همراهی کامل شش‌ماهه ویژه کاهش وزن بالای ۱۲ کیلوگرم', 'position' => 4],
            ['name' => 'دوره تثبیت وزن (۱ ماهه)', 'duration_value' => 1, 'duration_unit' => 'month', 'duration_days' => 30, 'price_toman' => 980000, 'discount_price_toman' => null, 'is_popular' => false, 'show_in_renew' => true, 'note' => 'تثبیت وزن پس از رسیدن به وزن هدف', 'position' => 5],
        ];

        foreach ($packages as $p) {
            Package::firstOrCreate(['name' => $p['name']], $p);
        }
    }

    private function seedQuestions(): void
    {
        $intake = [
            ['اهداف', 'q1_goal', 'مهم‌ترین هدف شما از مراجعه به کلینیک چیست؟', 'select', ['کاهش وزن و چربی', 'تثبیت وزن', 'عضله‌سازی و فرم‌دهی', 'بهبود شاخص‌های سلامتی']],
            ['سابقه', 'q2_prev_diet', 'آیا تاکنون تجربه رژیم لاغری داشته‌اید؟', 'select', ['بله، موفق بوده', 'بله، با بازگشت وزن', 'خیر، اولین بار است']],
            ['پزشکی', 'q3_diseases', 'آیا بیماری زمینه‌ای دارید؟', 'multi', ['دیابت یا پیش‌دیابت', 'کم‌کاری تیروئید', 'کبد چرب', 'فشار خون بالا', 'تنبلی تخمدان (PCOS)', 'مشکلات گوارشی', 'هیچ‌کدام']],
            ['پزشکی', 'q4_meds', 'داروها یا مکمل‌های مصرفی فعلی خود را بنویسید', 'textarea', null],
            ['پزشکی', 'q5_allergy', 'آیا به ماده غذایی خاصی حساسیت یا عدم تحمل دارید؟', 'text', null],
            ['سبک زندگی', 'q6_sleep', 'میانگین ساعت خواب شبانه شما چقدر است؟', 'select', ['کمتر از ۶ ساعت', '۶ تا ۷ ساعت', '۷ تا ۸ ساعت', 'بیش از ۸ ساعت']],
            ['سبک زندگی', 'q7_wake_time', 'معمولا چه ساعتی از خواب بیدار می‌شوید؟', 'time', null],
            ['سبک زندگی', 'q8_water', 'میزان مصرف آب روزانه شما چقدر است؟', 'select', ['کمتر از ۴ لیوان', '۴ تا ۶ لیوان', '۶ تا ۸ لیوان', 'بیش از ۸ لیوان']],
            ['فعالیت بدنی', 'q9_exercise', 'وضعیت فعالیت بدنی هفتگی شما چگونه است؟', 'select', ['بدون ورزش', 'پیاده‌روی سبک ۱ تا ۳ بار', 'ورزش منظم ۳ تا ۴ بار', 'تمرین حرفه‌ای ۵+ بار']],
            ['عادات غذایی', 'q10_craving', 'بیشتر در چه ساعتی دچار ریزه‌خواری یا هوس شیرینی می‌شوید؟', 'select', ['عصرها', 'آخر شب', 'بعد از غذا', 'تقریبا هیچ‌وقت']],
            ['سبک زندگی', 'q11_stress', 'میزان استرس روزانه خود را از ۱ تا ۵ چقدر ارزیابی می‌کنید؟', 'scale', ['min' => 1, 'max' => 5]],
            ['عادات غذایی', 'q12_eating_out', 'در هفته چند وعده غذای بیرون یا فست‌فود مصرف می‌کنید؟', 'select', ['تقریبا صفر', '۱ تا ۲ وعده', '۳ تا ۵ وعده', 'بیش از ۵ وعده']],
            ['عادات غذایی', 'q13_breakfast', 'آیا صبحانه را به طور منظم میل می‌کنید؟', 'select', ['بله هر روز', 'گاهی', 'خیر']],
            ['عادات غذایی', 'q14_dairy', 'مصرف لبنیات روزانه شما چگونه است؟', 'select', ['منظم', 'کم', 'اصلا مصرف نمی‌کنم']],
            ['عادات غذایی', 'q15_caffeine', 'میزان مصرف چای و قهوه روزانه شما چقدر است؟', 'select', ['۱ تا ۲ فنجان', '۳ تا ۵ فنجان', 'بیش از ۵ فنجان']],
            ['پزشکی', 'q16_digestion', 'آیا مشکل یبوست، نفخ یا رفلاکس معده دارید؟', 'multi', ['یبوست', 'نفخ', 'رفلاکس', 'هیچ‌کدام']],
            ['عادات غذایی', 'q17_disliked_foods', 'کدام غذاها را اصلا دوست ندارید؟', 'text', null],
            ['تکمیلی', 'q18_notes', 'توضیحات تکمیلی برای کارشناس تغذیه', 'textarea', null],
        ];

        foreach ($intake as $i => [$section, $code, $label, $type, $opts]) {
            Question::firstOrCreate(
                ['code' => $code],
                ['set' => 'intake', 'section' => $section, 'position' => $i + 1, 'label' => $label, 'type' => $type, 'options' => $opts, 'is_active' => true]
            );
        }

        $beforeNext = [
            ['ارزیابی', 'bn1_satisfaction', 'میزان رضایت شما از دوره قبلی چقدر بود؟', 'scale', ['min' => 1, 'max' => 5]],
            ['ارزیابی', 'bn2_hardest_meal', 'رعایت کدام وعده برای شما سخت‌تر بود؟', 'select', ['صبحانه', 'ناهار', 'عصرانه', 'شام']],
            ['ارزیابی', 'bn3_hunger', 'آیا در طول روز احساس گرسنگی آزاردهنده داشتید؟', 'select', ['خیر اصلا', 'گاهی عصرها', 'بله زیاد']],
            ['ارزیابی', 'bn4_energy', 'سطح انرژی روزانه شما در این دوره چطور بود؟', 'select', ['عالی', 'معمولی', 'کمتر از قبل']],
            ['ارزیابی', 'bn5_requests', 'تغییر یا درخواست خاصی برای دوره جدید دارید؟', 'textarea', null],
        ];

        foreach ($beforeNext as $i => [$section, $code, $label, $type, $opts]) {
            Question::firstOrCreate(
                ['code' => $code],
                ['set' => 'before_next', 'section' => $section, 'position' => $i + 1, 'label' => $label, 'type' => $type, 'options' => $opts, 'is_active' => true]
            );
        }
    }

    private function seedSmsTemplatesAndAutoRules(): void
    {
        // SHSMS pattern name for login OTP is `app-otp` (panel-defined). Migrate any mistaken `login-otp` row.
        if (! SmsTemplate::where('provider_name', 'app-otp')->exists()) {
            SmsTemplate::where('provider_name', 'login-otp')->update(['provider_name' => 'app-otp']);
        }

        // SHSMS approved templates strictly using positional %param1%, %param2% placeholders per shsms-setup-guide.md
        $templates = [
            ['app-otp', 'کد ورود مراجع', [['token' => 'param1', 'var' => 'code']], 'کد تایید Heidari Diet: %param1%', true],
            ['program-activated', 'فعال‌سازی دوره جدید', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'days']], '%param1% عزیز، دوره %param2% روزه Heidari Diet برای شما فعال شد.', true],
            ['missed-meal-reminder', 'یادآوری وعده ثبت‌نشده', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'meal']], '%param1% عزیز، ثبت وعده %param2% امروز را فراموش نکنید.', false],
            ['meal-time-now', 'یادآوری زمان وعده', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'meal']], '%param1% عزیز، زمان وعده %param2% رسیده است.', false],
            ['no-log-today', 'ثبت نکردن امروز', [['token' => 'param1', 'var' => 'name']], '%param1% عزیز، امروز هنوز وعده‌ای ثبت نکرده‌اید.', false],
            ['we-miss-you', 'پیگیری عدم ثبت متوالی', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'days']], '%param1% عزیز، %param2% روز است گزارشی ثبت نکرده‌اید. همراهتان هستیم!', false],
            ['renew-reminder', 'یادآوری نزدیک شدن پایان دوره', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'days']], '%param1% عزیز، تا پایان دوره شما %param2% روز باقی مانده است.', false],
            ['renew-discount', 'پیشنهاد تمدید پس از پایان دوره', [['token' => 'param1', 'var' => 'name'], ['token' => 'param2', 'var' => 'percent']], '%param1% عزیز، دوره جدید خود را با %param2% درصد تخفیف تمدید کنید.', false],
            ['generic-text', 'پیام آزاد / اطلاع‌رسانی کلینیک', [['token' => 'param1', 'var' => 'message']], 'Heidari Diet: %param1%', true],
        ];

        $map = [];
        foreach ($templates as [$providerName, $title, $paramsMap, $preview, $isSystem]) {
            $map[$providerName] = SmsTemplate::firstOrCreate(
                ['provider_name' => $providerName],
                ['title' => $title, 'params_map' => $paramsMap, 'preview_text' => $preview, 'status' => 'approved', 'is_system' => $isSystem]
            );
        }

        $lunchId = MealType::where('slug', 'lunch')->value('id');

        $rules = [
            [
                'title' => 'یادآوری ثبت نکردن ناهار',
                'condition_type' => 'miss_meal',
                'condition_params' => ['meal_type_id' => $lunchId, 'delay_min' => 30],
                'frequency_cap' => 'daily',
                'channel_app' => true,
                'channel_sms' => false,
                'app_body' => '{نام} عزیز، از زمان وعده {وعده} گذشته. همین حالا با عکس یا متن ثبتش کن تا گزارش امروزت کامل بشه.',
                'sms_template_id' => $map['missed-meal-reminder']->id,
                'is_active' => true,
            ],
            [
                'title' => 'هشدار عبور از سقف کالری روزانه',
                'condition_type' => 'over_cap',
                'condition_params' => [],
                'frequency_cap' => 'daily',
                'channel_app' => true,
                'channel_sms' => false,
                'app_body' => '{نام} عزیز، مجموع کالری ثبت‌شده امروز شما از سقف روزانه عبور کرده است. وعده بعدی را سبک‌تر انتخاب کنید.',
                'is_active' => true,
            ],
            [
                'title' => 'تشویق تکمیل تمام وعده‌های روز',
                'condition_type' => 'all_meals',
                'condition_params' => ['n' => 1],
                'frequency_cap' => 'daily',
                'channel_app' => true,
                'channel_sms' => false,
                'app_body' => '{نام} عزیز، آفرین! تمام وعده‌های امروزت با موفقیت ثبت شد.',
                'is_active' => true,
            ],
            [
                'title' => 'یادآوری ۳ روز مانده به پایان دوره',
                'condition_type' => 'end_before',
                'condition_params' => ['n' => 3],
                'frequency_cap' => 'once',
                'channel_app' => true,
                'channel_sms' => true,
                'app_body' => '{نام} عزیز، تنها {روز_مانده} روز تا پایان دوره شما باقی مانده. برای تمدید بدون وقفه اقدام کنید.',
                'sms_template_id' => $map['renew-reminder']->id,
                'is_active' => true,
            ],
            [
                'title' => 'پیگیری ۲ روز متوالی بدون ثبت',
                'condition_type' => 'no_log_streak',
                'condition_params' => ['n' => 2],
                'frequency_cap' => 'weekly',
                'channel_app' => true,
                'channel_sms' => false,
                'app_body' => '{نام} عزیز، دو روز است وعده‌ای ثبت نکرده‌ای. هر سوالی داری از کارشناست بپرس.',
                'sms_template_id' => $map['we-miss-you']->id,
                'is_active' => true,
            ],
        ];

        foreach ($rules as $r) {
            AutoRule::firstOrCreate(['title' => $r['title']], $r);
        }
    }

    private function seedArticleCategories(): void
    {
        $cats = [
            ['nutrition', 'اصول تغذیه', 1],
            ['recipes', 'دستور پخت رژیمی', 2],
            ['metabolism', 'متابولیسم و چربی‌سوزی', 3],
            ['habits', 'روانشناسی و عادت‌ها', 4],
            ['fitness', 'ورزش و فرم‌دهی', 5],
            ['supplements', 'مکمل و آزمایش‌ها', 6],
        ];

        foreach ($cats as [$slug, $name, $pos]) {
            ArticleCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'position' => $pos]);
        }
    }

    private function seedFoodCatalog(): void
    {
        if (FoodCatalog::count() >= 100) {
            return;
        }

        // [name, category, default_unit, grams_per_unit, kcal_per_unit, P, C, F, fiber] -> converted to per 100g cleanly
        $foods = [
            ['نان سنگک', 'نان و غلات', 'کف دست', 30, 80, 2.8, 16, 0.5, 1.8],
            ['نان بربری', 'نان و غلات', 'کف دست', 30, 82, 2.6, 16.5, 0.6, 1.2],
            ['نان تافتون', 'نان و غلات', 'کف دست', 25, 70, 2.2, 14, 0.4, 0.9],
            ['نان لواش', 'نان و غلات', 'کف دست', 20, 56, 1.8, 11.5, 0.3, 0.7],
            ['نان تست جو سبوس‌دار', 'نان و غلات', 'برش', 30, 75, 3.2, 13.5, 1.0, 2.4],
            ['تخم‌مرغ آب‌پز', 'صبحانه و پروتئین', 'عدد', 55, 78, 6.5, 0.6, 5.3, 0],
            ['نیمرو با روغن کم', 'صبحانه و پروتئین', 'عدد', 60, 105, 6.5, 0.6, 8.2, 0],
            ['سفیده تخم‌مرغ آب‌پز', 'صبحانه و پروتئین', 'عدد', 35, 18, 3.8, 0.2, 0.1, 0],
            ['املت گوجه فرنگی', 'صبحانه و پروتئین', 'پرس', 180, 220, 12, 10, 14, 2.0],
            ['پنیر سفید ایرانی کم‌چرب', 'لبنیات', 'قوطی کبریت', 30, 65, 5.2, 1.0, 4.4, 0],
            ['پنیر لبنه کم‌چرب', 'لبنیات', 'قاشق غذاخوری', 25, 45, 2.5, 1.2, 3.2, 0],
            ['پنیر کاتیج', 'لبنیات', 'قاشق غذاخوری', 30, 30, 3.8, 1.0, 1.1, 0],
            ['گردو', 'آجیل و چربی سالم', 'عدد کامل', 10, 65, 1.5, 1.4, 6.5, 0.7],
            ['بادام درختی خام', 'آجیل و چربی سالم', 'عدد', 1.2, 7, 0.25, 0.25, 0.6, 0.15],
            ['پسته خام', 'آجیل و چربی سالم', 'عدد', 1.0, 6, 0.2, 0.3, 0.45, 0.1],
            ['فندق خام', 'آجیل و چربی سالم', 'عدد', 1.5, 9, 0.2, 0.25, 0.9, 0.15],
            ['کره بادام‌زمینی طبیعی', 'آجیل و چربی سالم', 'قاشق غذاخوری', 16, 95, 4.0, 3.2, 8.0, 1.2],
            ['ارده کنجد', 'آجیل و چربی سالم', 'قاشق غذاخوری', 15, 90, 2.6, 3.0, 8.0, 1.0],
            ['عسل طبیعی', 'صبحانه و پروتئین', 'قاشق چای‌خوری', 7, 22, 0, 5.8, 0, 0],
            ['خرما مضافتی', 'میوه و خشکبار', 'عدد', 12, 34, 0.3, 8.8, 0.1, 0.9],
            ['جو دوسر پرک', 'نان و غلات', 'قاشق غذاخوری', 15, 56, 2.0, 9.8, 1.0, 1.5],
            ['اوتمیل با شیر کم‌چرب', 'صبحانه و پروتئین', 'کاسه', 250, 240, 11, 36, 5.5, 4.5],
            ['عدسی خانگی', 'صبحانه و پروتئین', 'کاسه متوسط', 240, 230, 14, 36, 3.5, 8.5],
            ['حلیم گندم بدون روغن', 'صبحانه و پروتئین', 'کاسه متوسط', 250, 290, 15, 42, 6.5, 3.0],
            ['شیر کم‌چرب ۱.۵ درصد', 'لبنیات', 'لیوان', 240, 110, 8.2, 12, 3.6, 0],
            ['ماست یونانی کم‌چرب', 'لبنیات', 'کاسه کوچک', 150, 115, 13, 6.5, 3.8, 0],
            ['ماست کم‌چرب', 'لبنیات', 'کاسه کوچک', 150, 85, 6.5, 9.5, 2.2, 0],
            ['دوغ کم‌نمک بدون گاز', 'نوشیدنی', 'لیوان', 240, 48, 3.0, 4.5, 1.8, 0],
            ['چای سیاه بدون قند', 'نوشیدنی', 'فنجان', 180, 2, 0, 0.4, 0, 0],
            ['قهوه تلخ (اسپرسو / امریکانو)', 'نوشیدنی', 'فنجان', 150, 5, 0.2, 0.5, 0, 0],
            ['لاته با شیر کم‌چرب بدون شکر', 'نوشیدنی', 'لیوان', 240, 95, 6.5, 9.5, 3.0, 0],
            ['برنج سفید آبکش شده', 'برنج و پلو', 'قاشق غذاخوری', 25, 34, 0.7, 7.2, 0.2, 0.1],
            ['برنج کته کم‌روغن', 'برنج و پلو', 'قاشق غذاخوری', 25, 36, 0.7, 7.3, 0.4, 0.1],
            ['برنج قهوه‌ای پخته', 'برنج و پلو', 'قاشق غذاخوری', 25, 30, 0.7, 6.3, 0.25, 0.5],
            ['عدس‌پلو', 'برنج و پلو', 'قاشق غذاخوری', 28, 42, 1.5, 7.2, 0.8, 0.7],
            ['لوبیاپلو با گوشت', 'برنج و پلو', 'قاشق غذاخوری', 28, 46, 1.8, 6.8, 1.2, 0.6],
            ['سبزی‌پلو', 'برنج و پلو', 'قاشق غذاخوری', 25, 35, 0.7, 7.0, 0.4, 0.4],
            ['زرشک‌پلو', 'برنج و پلو', 'قاشق غذاخوری', 26, 39, 0.7, 7.8, 0.5, 0.2],
            ['ته‌دیگ نان یا سیب‌زمینی', 'برنج و پلو', 'تکه متوسط', 35, 130, 2.0, 16, 6.5, 0.8],
            ['خورش قورمه‌سبزی', 'خورش ایرانی', 'قاشق غذاخوری', 25, 42, 2.2, 1.8, 2.8, 0.6],
            ['خورش قیمه سیب‌زمینی', 'خورش ایرانی', 'قاشق غذاخوری', 25, 44, 2.3, 3.4, 2.4, 0.6],
            ['خورش قیمه بادمجان', 'خورش ایرانی', 'قاشق غذاخوری', 25, 46, 2.2, 2.8, 2.9, 0.7],
            ['خورش فسنجان', 'خورش ایرانی', 'قاشق غذاخوری', 25, 68, 2.1, 3.6, 5.2, 0.5],
            ['خورش کرفس', 'خورش ایرانی', 'قاشق غذاخوری', 25, 36, 2.2, 1.6, 2.2, 0.6],
            ['خورش بامیه', 'خورش ایرانی', 'قاشق غذاخوری', 25, 34, 2.1, 2.2, 1.8, 0.6],
            ['خورش آلو اسفناج', 'خورش ایرانی', 'قاشق غذاخوری', 25, 38, 2.3, 2.6, 2.0, 0.6],
            ['خورش مرغ و هویج', 'خورش ایرانی', 'قاشق غذاخوری', 25, 32, 2.8, 2.0, 1.4, 0.4],
            ['جوجه کباب سینه مرغ', 'پروتئین و کباب', 'سیخ', 180, 290, 48, 2, 9.5, 0],
            ['سینه مرغ گریل یا آب‌پز', 'پروتئین و کباب', '۱۰۰ گرم', 100, 165, 31, 0, 3.6, 0],
            ['ران مرغ پخته بدون پوست', 'پروتئین و کباب', '۱۰۰ گرم', 100, 195, 26, 0, 9.8, 0],
            ['کباب کوبیده گوسفندی', 'پروتئین و کباب', 'سیخ', 100, 275, 19, 2.5, 21, 0],
            ['کباب برگ گوساله', 'پروتئین و کباب', 'سیخ', 150, 310, 39, 1, 16, 0],
            ['کباب چنجه', 'پروتئین و کباب', 'سیخ', 150, 330, 36, 1, 20, 0],
            ['ماهی قزل‌آلا گریل یا فرپز', 'پروتئین و کباب', 'فیله ۱۵۰ گرمی', 150, 240, 33, 0, 11, 0],
            ['ماهی سالمون گریل', 'پروتئین و کباب', 'فیله ۱۵۰ گرمی', 150, 310, 34, 0, 19, 0],
            ['تن ماهی در آب نمک', 'پروتئین و کباب', 'قوطی کوچک', 120, 145, 32, 0, 1.5, 0],
            ['میگو گریل یا بخارپز', 'پروتئین و کباب', '۱۰۰ گرم', 100, 105, 22, 0.5, 1.2, 0],
            ['گوشت خورشتی گوساله پخته', 'پروتئین و کباب', 'تکه متوسط', 30, 68, 8.5, 0, 3.6, 0],
            ['کتلت خانگی', 'غذاهای ایرانی', 'عدد متوسط', 65, 155, 8.5, 10, 9.2, 0.9],
            ['کوکو سبزی', 'غذاهای ایرانی', 'برش متوسط', 80, 160, 7.5, 6.5, 11.5, 2.2],
            ['کوکو سیب‌زمینی', 'غذاهای ایرانی', 'عدد متوسط', 75, 150, 4.5, 16, 7.5, 1.4],
            ['میرزاقاسمی', 'غذاهای ایرانی', 'کاسه متوسط', 180, 210, 8.5, 12, 14.5, 4.2],
            ['کشک بادمجان کم‌روغن', 'غذاهای ایرانی', 'کاسه متوسط', 180, 225, 9.5, 14, 14.5, 4.5],
            ['آش رشته', 'غذاهای ایرانی', 'کاسه متوسط', 280, 285, 11, 44, 7.2, 6.8],
            ['آش جو', 'غذاهای ایرانی', 'کاسه متوسط', 280, 240, 10, 40, 4.8, 6.5],
            ['سوپ جو و مرغ', 'غذاهای ایرانی', 'کاسه متوسط', 260, 175, 12, 24, 3.5, 3.2],
            ['سوپ سبزیجات و عدس', 'غذاهای ایرانی', 'کاسه متوسط', 260, 155, 8.5, 25, 2.2, 5.8],
            ['آبگوشت دیزی بدون چربی اضافه', 'غذاهای ایرانی', 'کاسه', 300, 340, 22, 26, 16, 5.0],
            ['خوراک لوبیا چیتی', 'غذاهای ایرانی', 'کاسه متوسط', 220, 245, 13, 38, 4.2, 9.5],
            ['ماکارونی با سس گوشت', 'غذاهای ایرانی', 'کفگیر', 140, 235, 10, 34, 6.5, 2.0],
            ['الویه خانگی کم‌سس', 'غذاهای ایرانی', 'قاشق غذاخوری', 30, 52, 2.4, 4.5, 2.8, 0.5],
            ['دلمه برگ مو', 'غذاهای ایرانی', 'عدد', 35, 58, 2.2, 7.5, 2.2, 0.8],
            ['کوفته تبریزی', 'غذاهای ایرانی', 'نصف عدد', 160, 270, 17, 22, 12.5, 2.5],
            ['سالاد شیرازی', 'سبزیجات و سالاد', 'کاسه متوسط', 160, 45, 1.6, 9.0, 0.4, 2.2],
            ['سالاد فصل بدون سس', 'سبزیجات و سالاد', 'کاسه بزرگ', 180, 52, 2.2, 10, 0.5, 3.6],
            ['سالاد سزار با مرغ گریل', 'سبزیجات و سالاد', 'بشقاب', 280, 340, 31, 16, 16, 3.8],
            ['سبزی خوردن تازه', 'سبزیجات و سالاد', 'بشقاب کوچک', 80, 22, 1.5, 4.0, 0.2, 2.4],
            ['خیار بوته‌ای', 'سبزیجات و سالاد', 'عدد متوسط', 100, 16, 0.7, 3.6, 0.1, 0.8],
            ['گوجه فرنگی', 'سبزیجات و سالاد', 'عدد متوسط', 120, 22, 1.1, 4.8, 0.2, 1.4],
            ['هویج خام', 'سبزیجات و سالاد', 'عدد متوسط', 70, 29, 0.7, 6.7, 0.2, 2.0],
            ['کلم بروکلی بخارپز', 'سبزیجات و سالاد', 'لیوان', 150, 52, 3.7, 10, 0.6, 5.1],
            ['کدو سبز گریل', 'سبزیجات و سالاد', 'عدد متوسط', 150, 28, 1.8, 5.0, 0.4, 1.6],
            ['سیب‌زمینی آب‌پز یا تنوری', 'سبزیجات و سالاد', 'عدد متوسط', 150, 130, 3.0, 30, 0.2, 2.8],
            ['سیب‌زمینی سرخ‌کرده', 'فست‌فود', 'پرس کوچک', 100, 312, 3.4, 41, 15, 3.8],
            ['روغن زیتون فرابکر', 'آجیل و چربی سالم', 'قاشق چای‌خوری', 5, 45, 0, 0, 5.0, 0],
            ['زیتون سبز یا سیاه', 'آجیل و چربی سالم', 'عدد', 4, 6, 0.05, 0.25, 0.6, 0.1],
            ['آووکادو', 'آجیل و چربی سالم', 'نصف عدد', 75, 120, 1.5, 6.4, 11, 5.0],
            ['سس مایونز', 'چاشنی', 'قاشق غذاخوری', 15, 100, 0.1, 0.5, 11, 0],
            ['سیب درختی', 'میوه و خشکبار', 'عدد متوسط', 150, 78, 0.4, 21, 0.2, 3.6],
            ['موز', 'میوه و خشکبار', 'عدد متوسط', 115, 102, 1.2, 26, 0.3, 3.0],
            ['پرتقال', 'میوه و خشکبار', 'عدد متوسط', 140, 66, 1.3, 16.5, 0.2, 3.4],
            ['نارنگی', 'میوه و خشکبار', 'عدد متوسط', 90, 47, 0.7, 12, 0.2, 1.6],
            ['کیوی', 'میوه و خشکبار', 'عدد متوسط', 75, 46, 0.9, 11, 0.4, 2.3],
            ['انار دان‌شده', 'میوه و خشکبار', 'نصف لیوان', 90, 75, 1.5, 17, 1.0, 3.6],
            ['هندوانه', 'میوه و خشکبار', 'قاچ متوسط', 200, 60, 1.2, 15, 0.3, 0.8],
            ['خربزه یا طالبی', 'میوه و خشکبار', 'قاچ متوسط', 200, 68, 1.6, 16, 0.4, 1.8],
            ['انگور', 'میوه و خشکبار', 'یک لیوان', 150, 104, 1.1, 27, 0.2, 1.4],
            ['هلو یا شلیل', 'میوه و خشکبار', 'عدد متوسط', 150, 60, 1.4, 14.5, 0.4, 2.2],
            ['توت‌فرنگی', 'میوه و خشکبار', 'یک لیوان', 150, 48, 1.0, 11.5, 0.4, 3.0],
            ['گیلاس یا آلبالو', 'میوه و خشکبار', 'یک لیوان', 140, 88, 1.5, 22, 0.3, 2.9],
            ['انجیر تازه', 'میوه و خشکبار', 'عدد متوسط', 50, 37, 0.4, 9.6, 0.15, 1.5],
            ['کشمش یا مویز', 'میوه و خشکبار', 'قاشق غذاخوری', 15, 45, 0.5, 11.8, 0.1, 0.6],
            ['توت خشک', 'میوه و خشکبار', 'قاشق غذاخوری', 15, 48, 0.6, 11.5, 0.2, 1.4],
            ['شکلات تلخ ۷۰ تا ۸۵ درصد', 'میان‌وعده و شیرینی', 'مربع', 10, 58, 0.9, 3.8, 4.3, 1.1],
            ['بیسکویت ساقه طلایی', 'میان‌وعده و شیرینی', 'عدد', 16, 75, 1.3, 11.2, 2.7, 0.9],
            ['ذرت بوداده کم‌روغن', 'میان‌وعده و شیرینی', '۲ لیوان', 20, 78, 2.4, 15, 1.0, 2.8],
            ['نخودچی کشمش', 'میان‌وعده و شیرینی', 'قاشق غذاخوری', 20, 68, 2.1, 13.5, 0.7, 1.6],
            ['پیتزا مخلوط یا پپرونی', 'فست‌فود', 'اسلایس متوسط', 110, 285, 12, 32, 12, 2.0],
            ['همبرگر خانگی کم‌روغن', 'فست‌فود', 'عدد', 220, 430, 28, 36, 18, 3.0],
            ['ساندویچ فیله مرغ گریل', 'فست‌فود', 'عدد', 240, 380, 34, 40, 8.5, 3.2],
            ['فلافل با نان ساندویچی', 'فست‌فود', 'ساندویچ', 250, 520, 17, 64, 21, 7.5],
            ['کیک خانگی ساده', 'میان‌وعده و شیرینی', 'برش متوسط', 60, 210, 3.5, 30, 8.5, 0.6],
            ['بستنی سنتی یا وانیلی', 'میان‌وعده و شیرینی', 'اسکوپ', 70, 155, 2.8, 19, 7.8, 0],
            ['نوشابه گازدار معمولی', 'نوشیدنی', 'لیوان', 250, 105, 0, 27, 0, 0],
            ['آب پرتقال طبیعی', 'نوشیدنی', 'لیوان', 240, 112, 1.7, 26, 0.5, 0.5],
            ['پروتئین وی', 'مکمل و ورزشی', 'اسکوپ', 30, 120, 24, 3.0, 1.5, 0],
            ['دانه چیا', 'آجیل و چربی سالم', 'قاشق غذاخوری', 12, 58, 2.0, 5.0, 3.7, 4.1],
            ['تخمه آفتابگردان مغز', 'آجیل و چربی سالم', 'قاشق غذاخوری', 12, 70, 2.5, 2.4, 6.1, 1.0],
            ['کنجد', 'آجیل و چربی سالم', 'قاشق چای‌خوری', 5, 29, 0.9, 1.2, 2.5, 0.6],
        ];

        foreach ($foods as [$name, $cat, $unit, $g, $kcal, $p, $c, $f, $fi]) {
            $factor = $g > 0 ? (100 / $g) : 1;
            FoodCatalog::firstOrCreate(
                ['name' => $name],
                [
                    'category' => $cat,
                    'default_unit' => $unit,
                    'grams_per_unit' => $g,
                    'kcal_per_100g' => round($kcal * $factor, 2),
                    'protein_per_100g' => round($p * $factor, 2),
                    'carbs_per_100g' => round($c * $factor, 2),
                    'fat_per_100g' => round($f * $factor, 2),
                    'fiber_per_100g' => round($fi * $factor, 2),
                ]
            );
        }
    }
}
