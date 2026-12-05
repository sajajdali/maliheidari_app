<?php

namespace Database\Seeders;

use App\Domain\Clients\Models\AdminNote;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientDisease;
use App\Domain\Content\Models\Article;
use App\Domain\Content\Models\ArticleCategory;
use App\Domain\Content\Models\FeaturedArticle;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Logging\Models\AiRequest;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Models\FoodLogItem;
use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\Package;
use App\Domain\Programs\Models\Program;
use App\Domain\Programs\Models\ProgramMeal;
use App\Domain\Staff\Models\Staff;
use App\Services\AI\OpenAiPricing;
use Illuminate\Database\Seeder;

class DemoClinicSeeder extends Seeder
{
    public function run(): void
    {
        if (Client::where('mobile', '09121112233')->exists()) {
            return;
        }

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->startOfDay();
        $owner = Staff::where('username', 'm.heidari')->first();
        $expert1 = Staff::where('username', 'expert.1')->first();
        $expert2 = Staff::where('username', 'expert.2')->first();

        $tpl5 = DietTemplate::with('meals.mealType')->where('name', 'like', '%۵ وعده%')->first();
        $tpl3 = DietTemplate::with('meals.mealType')->where('name', 'like', '%۳ وعده%')->first();
        $tplFasting = DietTemplate::with('meals.mealType')->where('name', 'like', '%فستینگ%')->first();
        $pkg60 = Package::where('duration_days', 60)->first();
        $pkg30 = Package::where('duration_days', 30)->first();

        $summaryService = app(DailySummaryService::class);

        // 1. Main active demo client (Sara Mohammadi - 09121112233)
        $sara = Client::create([
            'code' => 'HC-1001',
            'first_name' => 'سارا',
            'last_name' => 'محمدی',
            'mobile' => '09121112233',
            'gender' => 'female',
            'birth_date' => '1992-05-14',
            'height_cm' => 165,
            'city' => 'تهران',
            'job' => 'طراح گرافیک',
            'referrer' => 'اینستاگرام',
            'assigned_staff_id' => $expert1?->id,
            'status' => 'active',
            'chat_enabled' => true,
            'intake_completed' => true,
            'last_seen_at' => now()->subMinutes(12),
        ]);
        ClientDisease::create(['client_id' => $sara->id, 'name' => 'کم‌کاری تیروئید کنترل‌شده']);
        AdminNote::create([
            'client_id' => $sara->id,
            'staff_id' => $expert1?->id ?? $owner->id,
            'body' => 'یادداشت محرمانه کلینیک: سارا در هفته دوم همکاری عالی دارد؛ عصرها هوس شیرینی دارد پس عصرانه پروتئینی پیشنهاد شد.',
            'pinned' => true,
        ]);

        $saraScan = InBodyScan::create([
            'client_id' => $sara->id,
            'uploaded_by_staff_id' => $expert1?->id,
            'confirmed_by_staff_id' => $expert1?->id,
            'image_path' => 'inbody/demo-sara.jpg',
            'scan_date' => $today->copy()->subDays(18)->toDateString(),
            'device_model' => 'InBody 270',
            'weight_kg' => 74.2,
            'bfm_kg' => 26.8,
            'pbf' => 36.1,
            'smm_kg' => 25.4,
            'ffm_kg' => 47.4,
            'bmi' => 27.3,
            'bmr_kcal' => 1394,
            'visceral_level' => 10,
            'whr' => 0.88,
            'inbody_score' => 69,
            'target_weight_kg' => 62.0,
            'recommended_kcal' => 1950,
            'status' => 'confirmed',
            'confirmed_at' => now()->subDays(18),
        ]);

        foreach ([[-18, 74.2], [-12, 73.1], [-6, 72.3], [-1, 71.5]] as [$dOff, $w]) {
            WeightEntry::create([
                'client_id' => $sara->id,
                'recorded_on' => $today->copy()->addDays($dOff)->toDateString(),
                'weight_kg' => $w,
                'source' => $dOff === -18 ? 'inbody' : 'clinic',
                'inbody_scan_id' => $dOff === -18 ? $saraScan->id : null,
            ]);
        }

        $saraProgram = $this->createProgramWithMeals($sara, $tpl5, $pkg60, $saraScan, $owner, $today->copy()->subDays(17), 60, 1520, 96, 168, 46, 22, 'active');

        for ($d = 10; $d >= 1; $d--) {
            $dayStr = $today->copy()->subDays($d)->toDateString();
            $kcal = [1480, 1510, 1690, 1460, 1530, 1180, 1505, 1495, 1540, 1470][10 - $d];
            $status = $kcal > 1520 ? 'over' : ($kcal >= 1292 ? 'near' : 'ok');
            DailySummary::create([
                'client_id' => $sara->id,
                'program_id' => $saraProgram->id,
                'day' => $dayStr,
                'kcal_target' => 1520,
                'kcal_consumed' => $kcal,
                'protein_g' => 92,
                'carbs_g' => 162,
                'fat_g' => 45,
                'fiber_g' => 21,
                'meals_logged' => 5,
                'meals_expected' => 5,
                'meals_missed' => 0,
                'status' => $status,
            ]);
        }

        $breakfastSlot = $saraProgram->meals->first();
        if ($breakfastSlot) {
            $bfLog = FoodLog::create([
                'client_id' => $sara->id,
                'program_id' => $saraProgram->id,
                'program_meal_id' => $breakfastSlot->id,
                'day' => $today->toDateString(),
                'title' => 'صبحانه نان سنگک، تخم‌مرغ و پنیر',
                'method' => 'text',
                'raw_input' => '۲ کف دست نان سنگک، ۱ تخم‌مرغ آب‌پز، ۳۰ گرم پنیر کم‌چرب و ۱ گردو',
                'status' => 'confirmed',
                'total_kcal' => 368,
                'protein_g' => 18.8,
                'carbs_g' => 35.0,
                'fat_g' => 17.2,
                'fiber_g' => 4.3,
                'ai_recommendation' => 'صبحانه عالی با پروتئین و چربی سالم متعادل.',
                'logged_at' => now()->setTime(8, 35),
            ]);
            FoodLogItem::insert([
                ['food_log_id' => $bfLog->id, 'name' => 'نان سنگک', 'amount' => 2, 'unit' => 'کف دست', 'grams' => 60, 'kcal' => 160, 'protein_g' => 5.6, 'carbs_g' => 32, 'fat_g' => 1.0, 'fiber_g' => 3.6, 'position' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['food_log_id' => $bfLog->id, 'name' => 'تخم‌مرغ آب‌پز', 'amount' => 1, 'unit' => 'عدد', 'grams' => 55, 'kcal' => 78, 'protein_g' => 6.5, 'carbs_g' => 0.6, 'fat_g' => 5.3, 'fiber_g' => 0, 'position' => 2, 'created_at' => now(), 'updated_at' => now()],
                ['food_log_id' => $bfLog->id, 'name' => 'پنیر سفید کم‌چرب', 'amount' => 1, 'unit' => 'قوطی کبریت', 'grams' => 30, 'kcal' => 65, 'protein_g' => 5.2, 'carbs_g' => 1.0, 'fat_g' => 4.4, 'fiber_g' => 0, 'position' => 3, 'created_at' => now(), 'updated_at' => now()],
                ['food_log_id' => $bfLog->id, 'name' => 'گردو', 'amount' => 1, 'unit' => 'عدد کامل', 'grams' => 10, 'kcal' => 65, 'protein_g' => 1.5, 'carbs_g' => 1.4, 'fat_g' => 6.5, 'fiber_g' => 0.7, 'position' => 4, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }
        $summaryService->recalculate($sara, $saraProgram, $today->toDateString(), false);

        $saraConv = Conversation::create([
            'client_id' => $sara->id,
            'status' => 'open',
            'last_message_at' => now()->subMinutes(20),
            'unread_staff' => 1,
            'unread_client' => 0,
        ]);
        ChatMessage::create(['conversation_id' => $saraConv->id, 'sender_type' => 'staff', 'sender_id' => $expert1?->id ?? $owner->id, 'body' => 'سلام سارا جان، هفته دوم رو چطور پیش می‌بری؟ وضعیت انرژی‌ات چطوره؟']);
        ChatMessage::create(['conversation_id' => $saraConv->id, 'sender_type' => 'client', 'sender_id' => $sara->id, 'body' => 'سلام خانم دکتر، عالیه! خیلی احساس سبکی دارم. فقط برای شام امشب می‌تونم جای مرغ ماهی بخورم؟']);

        InboxMessage::create([
            'client_id' => $sara->id,
            'kind' => 'encourage',
            'title' => 'خوش آمدید به دوره تحول ۶۰ روزه',
            'body' => 'برنامه اختصاصی شما با سقف ۱۵۲۰ کیلوکالری فعال است. هر روز وعده‌ها را با عکس یا متن ثبت کنید.',
            'show_as_popup' => false,
            'read_at' => now()->subDays(16),
        ]);

        // 2. Active client #2 (Reza Karimi - 09122223344, assigned to expert2)
        $reza = Client::create([
            'code' => 'HC-1002',
            'first_name' => 'رضا',
            'last_name' => 'کریمی',
            'mobile' => '09122223344',
            'gender' => 'male',
            'birth_date' => '1988-09-10',
            'height_cm' => 178,
            'city' => 'تهران',
            'assigned_staff_id' => $expert2?->id,
            'status' => 'active',
            'chat_enabled' => true,
            'last_seen_at' => now()->subHours(2),
        ]);
        $rezaProg = $this->createProgramWithMeals($reza, $tplFasting, $pkg30, null, $owner, $today->copy()->subDays(26), 30, 1980, 138, 210, 60, 28, 'active');
        $summaryService->recalculate($reza, $rezaProg, $today->toDateString(), false);

        // 3. Active client #3 with CHAT CLOSED (Maryam Ahmadi - 09123334455)
        $maryam = Client::create([
            'code' => 'HC-1003',
            'first_name' => 'مریم',
            'last_name' => 'احمدی',
            'mobile' => '09123334455',
            'gender' => 'female',
            'birth_date' => '1996-02-18',
            'height_cm' => 160,
            'city' => 'کرج',
            'assigned_staff_id' => $expert1?->id,
            'status' => 'active',
            'chat_enabled' => false,
            'last_seen_at' => now()->subHours(5),
        ]);
        $maryamProg = $this->createProgramWithMeals($maryam, $tpl3, $pkg30, null, $owner, $today->copy()->subDays(10), 30, 1650, 95, 195, 50, 23, 'active');
        $maryamConv = Conversation::create(['client_id' => $maryam->id, 'status' => 'closed', 'closed_by_staff_id' => $expert1?->id, 'closed_at' => now()->subDays(1), 'last_message_at' => now()->subDays(2)]);
        ChatMessage::create(['conversation_id' => $maryamConv->id, 'sender_type' => 'staff', 'sender_id' => $expert1?->id ?? $owner->id, 'body' => 'مریم عزیز برنامه تثبیت شما با موفقیت تنظیم شد.']);
        $summaryService->recalculate($maryam, $maryamProg, $today->toDateString(), false);

        // 4. EXPIRED client (Ali Hosseini - 09124445566) for subscription lock testing
        $ali = Client::create([
            'code' => 'HC-1004',
            'first_name' => 'علی',
            'last_name' => 'حسینی',
            'mobile' => '09124445566',
            'gender' => 'male',
            'birth_date' => '1985-11-02',
            'height_cm' => 176,
            'city' => 'تهران',
            'assigned_staff_id' => $expert1?->id,
            'status' => 'expired',
            'chat_enabled' => false,
            'last_seen_at' => now()->subDays(4),
        ]);
        $this->createProgramWithMeals($ali, $tpl5, $pkg30, null, $owner, $today->copy()->subDays(35), 30, 1850, 125, 200, 56, 26, 'ended');

        // 5. NO_PROGRAM client (Niloofar Tehrani - 09125556677) ready for InBody & Activation
        Client::create([
            'code' => 'HC-1005',
            'first_name' => 'نیلوفر',
            'last_name' => 'تهرانی',
            'mobile' => '09125556677',
            'gender' => 'female',
            'birth_date' => '1994-07-22',
            'height_cm' => 168,
            'city' => 'تهران',
            'assigned_staff_id' => $expert1?->id,
            'status' => 'no_program',
            'chat_enabled' => true,
        ]);

        // Articles + Today's Featured Article
        $catNutrition = ArticleCategory::where('slug', 'nutrition')->first();
        $catMetabolism = ArticleCategory::where('slug', 'metabolism')->first();
        $catHabits = ArticleCategory::where('slug', 'habits')->first();
        $catRecipes = ArticleCategory::where('slug', 'recipes')->first();

        $featured = Article::create([
            'category_id' => $catNutrition->id,
            'author_staff_id' => $owner->id,
            'kind' => 'text',
            'title' => 'چرا مصرف پروتئین کافی در کاهش وزن از افت متابولیسم جلوگیری می‌کند؟',
            'slug' => 'protein-and-metabolism-in-weight-loss',
            'summary' => 'پروتئین علاوه بر حفظ توده عضلانی در کسری کالری، اثر گرمایی بالایی دارد و سیری طولانی‌تری ایجاد می‌کند.',
            'body' => '<p>یکی از رایج‌ترین اشتباهات در رژیم‌های لاغری، کاهش شدید کالری بدون توجه به سهم <strong>پروتئین روزانه</strong> است. زمانی که بدن در کسری کالری قرار می‌گیرد و پروتئین کافی دریافت نمی‌کند، بخشی از انرژی خود را از تجزیه بافت عضلانی تامین می‌کند.</p><h3>۳ مزیت کلیدی پروتئین در دوره لاغری</h3><ul><li><strong>حفظ عضلات و متابولیسم پایه (BMR):</strong> هر کیلوگرم عضله در حالت استراحت انرژی بیشتری نسبت به چربی می‌سوزاند.</li><li><strong>کنترل اشتها و هوس شیرینی:</strong> پروتئین هورمون‌های سیری را فعال کرده و نوسان قند خون را کم می‌کند.</li><li><strong>اثر گرمایی غذا (TEF):</strong> حدود ۲۰ تا ۳۰ درصد کالری پروتئین صرف هضم خود آن می‌شود.</li></ul><p>در کلینیک لاغری حیدری، میزان پروتئین شما دقیقاً بر اساس <em>توده بدون چربی (FFM)</em> در برگه اینبادی محاسبه می‌شود.</p>',
            'read_minutes' => 4,
            'status' => 'published',
            'published_at' => now()->subDays(2),
            'views_count' => 148,
        ]);

        FeaturedArticle::updateOrCreate(
            ['day' => $today->toDateString()],
            ['article_id' => $featured->id, 'set_by_staff_id' => $owner->id]
        );

        Article::create([
            'category_id' => $catHabits->id,
            'author_staff_id' => $owner->id,
            'kind' => 'text',
            'title' => 'راهکار علمی کنترل ریزه‌خواری عصرانه بدون احساس محرومیت',
            'slug' => 'control-evening-cravings',
            'summary' => 'چگونه با تنظیم میان‌وعده ساعت ۱۷ و دریافت فیبر کافی، میل به شیرینی را به حداقل برسانیم؟',
            'body' => '<p>بیشتر مراجعین بین ساعت ۱۶ تا ۱۹ بیشترین میل به تنقلات و شیرینی را تجربه می‌کنند. علت اصلی معمولاً فاصله زیاد بین ناهار و شام یا ناکافی بودن پروتئین ناهار است.</p><p>یک ترکیب ساده مثل <strong>ماست یونانی + ۵ عدد بادام</strong> یا <strong>سیب + یک قاشق کره بادام‌زمینی طبیعی</strong> می‌تواند قند خون را پایدار نگه دارد.</p>',
            'read_minutes' => 3,
            'status' => 'published',
            'published_at' => now()->subDays(5),
            'views_count' => 94,
        ]);

        Article::create([
            'category_id' => $catRecipes->id,
            'author_staff_id' => $owner->id,
            'kind' => 'text',
            'title' => 'طرز تهیه سالاد مرغ گریل و کینوا (۳۶۰ کیلوکالری)',
            'slug' => 'grilled-chicken-quinoa-salad',
            'summary' => 'یک شام سیرکننده، سریع و سرشار از پروتئین و فیبر برای روزهای شلوغ کاری.',
            'body' => '<p><strong>مواد لازم:</strong> ۱۲۰ گرم سینه مرغ گریل‌شده، ۴ قاشق کینوای پخته، کاهو رسمی، خیار، گوجه گیلاسی و ۱ قاشق چای‌خوری روغن زیتون به همراه آب لیموترش تازه.</p><p>این وعده حدود ۳۴ گرم پروتئین و ۶ گرم فیبر دارد و برای شام دوره‌های کاهش وزن ایده‌آل است.</p>',
            'read_minutes' => 3,
            'status' => 'published',
            'published_at' => now()->subDays(8),
            'views_count' => 112,
        ]);

        Article::create([
            'category_id' => $catMetabolism->id,
            'author_staff_id' => $owner->id,
            'kind' => 'text',
            'title' => 'نقش خواب باکیفیت در کاهش چربی شکمی (پیش‌نویس)',
            'slug' => 'sleep-and-visceral-fat',
            'summary' => 'کم‌خوابی چگونه سطح کورتیزول و گرلین را افزایش می‌دهد و سرعت چربی‌سوزی را کم می‌کند؟',
            'body' => '<p>تحقیقات نشان می‌دهد خواب کمتر از ۶ ساعت در شب باعث افزایش ترشح هورمون گرسنگی (گرلین) می‌شود.</p>',
            'read_minutes' => 5,
            'status' => 'draft',
            'views_count' => 0,
        ]);

        // Seed realistic OpenAI usage rows (exact OpenAiPricing USD calculations) & SHSMS logs for demo visibility
        $seedAi = [
            [$sara->id, 'inbody', InBodyScan::class, $saraScan->id, 'gpt-4o', 1680, 540, 1280, now()->subDays(18)],
            [$sara->id, 'food_photo', FoodLog::class, null, 'gpt-4o-mini', 1420, 290, 920, now()->subDays(5)],
            [$sara->id, 'food_photo', FoodLog::class, null, 'gpt-4o-mini', 1350, 260, 880, now()->subDays(3)],
            [$sara->id, 'food_text', FoodLog::class, null, 'gpt-4o-mini', 410, 240, 610, now()->subDays(1)],
            [$sara->id, 'food_photo', FoodLog::class, null, 'gpt-4o-mini', 1510, 310, 960, now()->subHours(2)],
            [$reza->id, 'inbody', InBodyScan::class, null, 'gpt-4o', 1750, 580, 1340, now()->subDays(14)],
            [$reza->id, 'food_photo', FoodLog::class, null, 'gpt-4o-mini', 1480, 300, 940, now()->subDays(2)],
            [$reza->id, 'food_text', FoodLog::class, null, 'gpt-4o-mini', 380, 210, 540, now()->subDays(1)],
            [$maryam->id, 'food_photo', FoodLog::class, null, 'gpt-4o-mini', 1390, 280, 890, now()->subDays(4)],
            [$maryam->id, 'food_text', FoodLog::class, null, 'gpt-4o-mini', 360, 195, 520, now()->subHours(6)],
            [$ali->id, 'inbody', InBodyScan::class, null, 'gpt-4o', 1620, 510, 1210, now()->subDays(25)],
        ];

        foreach ($seedAi as [$cid, $kind, $sType, $sId, $model, $tIn, $tOut, $ms, $ts]) {
            $cost = OpenAiPricing::calculate($model, $tIn, $tOut, 0);
            $req = AiRequest::create([
                'client_id' => $cid,
                'kind' => $kind,
                'subject_type' => $sType,
                'subject_id' => $sId,
                'provider' => 'openai',
                'model' => $model,
                'prompt_version' => $kind === 'inbody' ? 'inbody.v1' : 'food.v1',
                'tokens_in' => $tIn,
                'cached_tokens_in' => 0,
                'tokens_out' => $tOut,
                'input_cost_usd' => $cost['input_cost_usd'],
                'output_cost_usd' => $cost['output_cost_usd'],
                'cost_usd' => $cost['cost_usd'],
                'duration_ms' => $ms,
                'status' => 'ok',
                'is_simulated' => false,
                'raw_response' => ['seeded_demo' => true],
            ]);
            $req->timestamps = false;
            $req->created_at = $ts;
            $req->updated_at = $ts;
            $req->save();
        }

        $tplActivated = SmsTemplate::where('provider_name', 'program-activated')->first();
        $tplOtp = SmsTemplate::where('provider_name', 'login-otp')->first();
        $tplRenew = SmsTemplate::where('provider_name', 'renew-reminder')->first();

        $seedSms = [
            [$sara->id, $sara->mobile, $tplActivated?->id, 'program-activated', ['سارا', '60'], 1, 120, now()->subDays(17)],
            [$sara->id, $sara->mobile, $tplOtp?->id, 'login-otp', ['4821'], 1, 120, now()->subDays(1)],
            [$reza->id, $reza->mobile, $tplActivated?->id, 'program-activated', ['رضا', '30'], 1, 120, now()->subDays(26)],
            [$reza->id, $reza->mobile, $tplRenew?->id, 'renew-reminder', ['رضا', '3'], 1, 120, now()->subHours(5)],
            [$maryam->id, $maryam->mobile, $tplActivated?->id, 'program-activated', ['مریم', '30'], 1, 120, now()->subDays(10)],
        ];

        foreach ($seedSms as [$cid, $mob, $tid, $tName, $params, $segs, $costT, $ts]) {
            $log = SmsLog::create([
                'client_id' => $cid,
                'mobile' => $mob,
                'provider' => 'shsms',
                'sms_template_id' => $tid,
                'template_name' => $tName,
                'params' => $params,
                'request_payload' => ['receptor' => $mob, 'template' => $tName, 'param' => $params],
                'segments' => $segs,
                'cost_toman' => $costT,
                'status' => 'sent',
                'is_sandbox' => true,
                'provider_id' => 'shsms_demo_'.$cid.'_'.count($params),
                'http_status' => 200,
                'sent_at' => $ts,
            ]);
            $log->timestamps = false;
            $log->created_at = $ts;
            $log->updated_at = $ts;
            $log->save();
        }
    }

    private function createProgramWithMeals(
        Client $client,
        DietTemplate $template,
        Package $package,
        ?InBodyScan $scan,
        Staff $staff,
        $startsOn,
        int $durationDays,
        int $kcal,
        int $protein,
        int $carbs,
        int $fat,
        int $fiber,
        string $status
    ): Program {
        $program = Program::create([
            'client_id' => $client->id,
            'package_id' => $package->id,
            'diet_template_id' => $template->id,
            'inbody_scan_id' => $scan?->id,
            'created_by_staff_id' => $staff->id,
            'goal' => 'lose',
            'pace' => 'medium',
            'activity_level' => 'light',
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $startsOn->copy()->addDays($durationDays - 1)->toDateString(),
            'daily_kcal' => $kcal,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'fiber_g' => $fiber,
            'status' => $status,
        ]);

        foreach ($template->meals as $idx => $tm) {
            ProgramMeal::create([
                'program_id' => $program->id,
                'meal_type_id' => $tm->meal_type_id,
                'name' => $tm->mealType?->name ?? 'وعده',
                'position' => $idx + 1,
                'kcal_share_pct' => $tm->kcal_share_pct,
                'kcal_target' => (int) round($kcal * ($tm->kcal_share_pct / 100)),
                'window_start' => $tm->mealType?->window_start,
                'window_end' => $tm->mealType?->window_end,
            ]);
        }

        return $program->load('meals');
    }
}
