<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Billing\Models\Order;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\DietTemplateMeal;
use App\Domain\Programs\Models\MealType;
use App\Domain\Programs\Models\Package;
use App\Domain\Programs\Models\Program;
use App\Domain\Staff\Models\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PanelDietTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        $activeCounts = Program::where('status', 'active')
            ->selectRaw('diet_template_id, COUNT(*) as cnt')
            ->groupBy('diet_template_id')
            ->pluck('cnt', 'diet_template_id');

        $templates = DietTemplate::with(['meals' => fn ($q) => $q->orderBy('position')->with('mealType')])
            ->orderBy('id')
            ->get()
            ->map(fn (DietTemplate $t) => array_merge($t->toArray(), [
                'active_clients_count' => (int) ($activeCounts[$t->id] ?? 0),
            ]));

        return response()->json([
            'templates' => $templates,
            'meal_types' => MealType::where('is_active', true)->orderBy('position')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateTemplate($request);

        $template = DB::transaction(function () use ($data) {
            $tpl = DietTemplate::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_high_protein' => (bool) ($data['is_high_protein'] ?? false),
                'is_active' => $data['is_active'] ?? true,
            ]);

            foreach ($data['meals'] as $idx => $m) {
                DietTemplateMeal::create([
                    'diet_template_id' => $tpl->id,
                    'meal_type_id' => $m['meal_type_id'],
                    'position' => $idx + 1,
                    'kcal_share_pct' => $m['kcal_share_pct'],
                ]);
            }

            return $tpl->load('meals.mealType');
        });

        AuditLog::record($request->user(), 'diet_template.created', $template, null, null, $request->ip());

        return response()->json(['template' => $template], 201);
    }

    public function update(Request $request, DietTemplate $dietTemplate): JsonResponse
    {
        $data = $this->validateTemplate($request);

        DB::transaction(function () use ($dietTemplate, $data) {
            $dietTemplate->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_high_protein' => (bool) ($data['is_high_protein'] ?? $dietTemplate->is_high_protein),
                'is_active' => $data['is_active'] ?? $dietTemplate->is_active,
            ]);

            $dietTemplate->meals()->delete();
            foreach ($data['meals'] as $idx => $m) {
                DietTemplateMeal::create([
                    'diet_template_id' => $dietTemplate->id,
                    'meal_type_id' => $m['meal_type_id'],
                    'position' => $idx + 1,
                    'kcal_share_pct' => $m['kcal_share_pct'],
                ]);
            }
        });

        return response()->json(['template' => $dietTemplate->fresh('meals.mealType')]);
    }

    public function destroy(DietTemplate $dietTemplate): JsonResponse
    {
        $dietTemplate->update(['is_active' => false]);

        return response()->json(['ok' => true]);
    }

    public function packagesIndex(): JsonResponse
    {
        $monthAgo = now()->subDays(30);
        $sales30 = Order::where('status', 'paid')
            ->where('created_at', '>=', $monthAgo)
            ->selectRaw('package_id, COUNT(*) as cnt')
            ->groupBy('package_id')
            ->pluck('cnt', 'package_id');

        $activePrograms = Program::where('status', 'active')
            ->selectRaw('package_id, COUNT(*) as cnt')
            ->groupBy('package_id')
            ->pluck('cnt', 'package_id');

        $packages = Package::orderBy('position')->orderBy('id')->get()->map(fn (Package $p) => array_merge($p->toArray(), [
            'sales_30d' => (int) ($sales30[$p->id] ?? 0),
            'active_clients_count' => (int) ($activePrograms[$p->id] ?? 0),
        ]));

        return response()->json(['packages' => $packages]);
    }

    public function packageStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'duration_value' => ['required', 'integer', 'min:1', 'max:365'],
            'duration_unit' => ['required', 'in:day,month'],
            'duration_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'price_toman' => ['required', 'integer', 'min:0'],
            'discount_price_toman' => ['nullable', 'integer', 'min:0'],
            'is_popular' => ['sometimes', 'boolean'],
            'show_in_renew' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer'],
        ]);

        if (empty($data['duration_days'])) {
            $data['duration_days'] = $data['duration_unit'] === 'month'
                ? (int) $data['duration_value'] * 30
                : (int) $data['duration_value'];
        }

        $pkg = Package::create($data);

        return response()->json(['package' => $pkg], 201);
    }

    public function packageUpdate(Request $request, Package $package): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'duration_value' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'duration_unit' => ['sometimes', 'in:day,month'],
            'duration_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'price_toman' => ['sometimes', 'integer', 'min:0'],
            'discount_price_toman' => ['nullable', 'integer', 'min:0'],
            'is_popular' => ['sometimes', 'boolean'],
            'show_in_renew' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'integer'],
        ]);

        if (isset($data['duration_value']) || isset($data['duration_unit'])) {
            $val = (int) ($data['duration_value'] ?? $package->duration_value);
            $unit = (string) ($data['duration_unit'] ?? $package->duration_unit);
            $data['duration_days'] = $data['duration_days'] ?? ($unit === 'month' ? $val * 30 : $val);
        }

        $package->update($data);

        return response()->json(['package' => $package->fresh()]);
    }

    public function packageDestroy(Package $package): JsonResponse
    {
        $package->update(['is_active' => false]);

        return response()->json(['ok' => true]);
    }

    private function validateTemplate(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_high_protein' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'meals' => ['required', 'array', 'min:1'],
            'meals.*.meal_type_id' => ['required', 'integer', 'exists:meal_types,id'],
            'meals.*.kcal_share_pct' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $sum = collect($data['meals'])->sum('kcal_share_pct');
        abort_if($sum !== 100, 422, "مجموع سهم کالری وعده‌ها باید دقیقاً ۱۰۰ درصد باشد (فعلی: {$sum}٪).");

        return $data;
    }
}
