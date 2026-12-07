<?php

namespace App\Domain\Care\Services;

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Programs\Models\Program;

/**
 * Turns a confirmed InBody sheet into a client-friendly analysis (no sheet image):
 * weight, fat mass, muscle mass, visceral fat (+ what the level means), body water,
 * score, daily protein need, a realistic target weight (+5 kg over the sheet's lean target),
 * muscle-deficit warning, and change vs. the previous scan.
 *
 * status: good | warn | bad — always shipped with a Persian label, never colour alone.
 */
class InBodyInsights
{
    public function analyze(InBodyScan $s, Client $client, ?InBodyScan $prev = null, ?Program $program = null): array
    {
        $male = ($s->gender ?: $client->gender) === 'male';
        $h = (float) ($s->height_cm ?: $client->height_cm ?: 0) / 100;
        $w = $this->f($s->weight_kg);
        $bmi = $this->f($s->bmi) ?? ($w && $h ? round($w / ($h * $h), 1) : null);
        $pbf = $this->f($s->pbf);
        $bfm = $this->f($s->bfm_kg);
        $smm = $this->f($s->smm_kg);
        $vis = $s->visceral_level !== null ? (int) $s->visceral_level : null;
        $tbw = $this->f($s->tbw_l);
        $ffm = $this->f($s->ffm_kg);
        $muscleNeed = $this->f($s->muscle_control_kg);
        $smi = $this->f($s->smi);

        // ---- target weight: sheet's lean target (or BMI 22) + 5 kg, never "mannequin" thin ----
        $base = $this->f($s->target_weight_kg) ?? ($h ? round(22 * $h * $h, 1) : null);
        $target = $base !== null ? round($base + 5, 1) : null;
        if ($target !== null && $h) {
            $target = max($target, round(21.5 * $h * $h, 1)); // floor: BMI 21.5
        }
        $toTarget = ($target !== null && $w !== null) ? round($w - $target, 1) : null;

        // ---- protein need (g/day): program value if set, else 1.2 g × target weight ----
        $protein = $program?->protein_g ? (int) $program->protein_g : ($target ? (int) round(1.2 * $target) : ($w ? (int) round(1.0 * $w) : null));

        // ---- muscle deficit ----
        $smiLow = $smi !== null && $smi < ($male ? 7.0 : 5.7);
        $muscleDeficit = ($muscleNeed !== null && $muscleNeed >= 0.5) || $smiLow;

        $metrics = [];

        $metrics[] = $this->metric('weight', 'وزن', $w, 'کیلو', ...$this->bmiStatus($bmi), extra: $bmi !== null ? 'BMI '.$this->fa($bmi) : null, prev: $this->f($prev?->weight_kg), lowerIsBetter: true);

        [$fs, $ft] = $this->fatStatus($pbf, $male);
        $metrics[] = $this->metric('fat', 'تودهٔ چربی', $bfm, 'کیلو', $fs, $ft,
            extra: $pbf !== null ? 'درصد چربی '.$this->fa($pbf).'٪' : null, prev: $this->f($prev?->bfm_kg), lowerIsBetter: true,
            range: $pbf !== null ? ['value' => $pbf, 'min' => $male ? 10 : 18, 'max' => $male ? 20 : 28, 'scale_max' => $male ? 40 : 50, 'unit' => '٪'] : null);

        $metrics[] = $this->metric('muscle', 'تودهٔ عضله', $smm, 'کیلو',
            $muscleDeficit ? 'warn' : 'good',
            $muscleDeficit ? 'کمبود عضله' : 'عضلهٔ کافی',
            extra: $smi !== null ? 'شاخص عضله '.$this->fa($smi) : null, prev: $this->f($prev?->smm_kg), lowerIsBetter: false);

        [$vs, $vt, $vDesc] = $this->visceral($vis);
        $metrics[] = $this->metric('visceral', 'چربی احشایی', $vis, 'سطح', $vs, $vt, prev: $prev?->visceral_level !== null ? (float) $prev->visceral_level : null, lowerIsBetter: true);

        [$ws, $wt, $wDesc] = $this->water($tbw, $w, $ffm, $this->f($s->ecw_ratio), $male);
        $metrics[] = $this->metric('water', 'آب بدن', $tbw, 'لیتر', $ws, $wt, prev: $this->f($prev?->tbw_l), lowerIsBetter: null);

        $score = $s->inbody_score !== null ? (int) $s->inbody_score : null;

        $tips = [];
        if ($muscleDeficit) {
            $kg = $muscleNeed && $muscleNeed >= 0.5 ? 'حدود '.$this->fa($muscleNeed).' کیلو ' : '';
            $tips[] = ['tone' => 'warn', 'icon' => '💪', 'title' => 'بدنت عضلهٔ بیشتری لازم دارد', 'text' => "برای تناسب، {$kg}عضله باید اضافه شود. پروتئین روزانه‌ات را کامل بخور و هفته‌ای ۲ تا ۳ بار تمرین قدرتی سبک انجام بده."];
        }
        if ($vs !== 'good' && $vis !== null) {
            $tips[] = ['tone' => $vs, 'icon' => '🎯', 'title' => 'چربی احشایی را پایین بیاور', 'text' => 'قند، نان سفید و نوشابه را کم کن، روزانه پیاده‌روی کن و خوابت را کامل کن؛ چربی احشایی معمولاً زودتر از بقیهٔ چربی‌ها کم می‌شود.'];
        }
        if ($ws !== 'good') {
            $tips[] = ['tone' => 'warn', 'icon' => '💧', 'title' => 'آب بدن', 'text' => $wDesc];
        }

        return [
            'id' => $s->id,
            'scan_date' => $s->scan_date?->toDateString(),
            'device' => $s->device_model,
            'score' => $score,
            'score_label' => $this->scoreLabel($score),
            'metrics' => $metrics,
            'visceral' => ['level' => $vis, 'status' => $vs, 'label' => $vt, 'description' => $vDesc],
            'water' => ['liters' => $tbw, 'status' => $ws, 'label' => $wt, 'description' => $wDesc],
            'goals' => [
                'target_weight_kg' => $target,
                'to_target_kg' => $toTarget,
                'protein_g' => $protein,
                'kcal' => $program?->daily_kcal ? (int) $program->daily_kcal : ($s->recommended_kcal ? (int) $s->recommended_kcal : null),
                'bmr_kcal' => $s->bmr_kcal ? (int) $s->bmr_kcal : null,
            ],
            'muscle_deficit' => $muscleDeficit ? ['kg' => $muscleNeed && $muscleNeed >= 0.5 ? $muscleNeed : null] : null,
            'tips' => $tips,
            'has_previous' => $prev !== null,
            'previous_date' => $prev?->scan_date?->toDateString(),
        ];
    }

    private function metric(string $key, string $label, int|float|null $value, string $unit, string $status, string $statusText, ?string $extra = null, ?float $prev = null, ?bool $lowerIsBetter = null, ?array $range = null): array
    {
        $delta = ($value !== null && $prev !== null) ? round((float) $value - $prev, 1) : null;
        $trend = null;
        if ($delta !== null && abs($delta) >= 0.1 && $lowerIsBetter !== null) {
            $trend = ($delta < 0) === $lowerIsBetter ? 'better' : 'worse';
        }

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'unit' => $unit,
            'status' => $status,
            'status_text' => $statusText,
            'extra' => $extra,
            'delta' => $delta,
            'trend' => $trend,
            'range' => $range,
        ];
    }

    /** @return array{0:string,1:string} */
    private function bmiStatus(?float $bmi): array
    {
        return match (true) {
            $bmi === null => ['good', '—'],
            $bmi < 18.5 => ['warn', 'کم‌وزن'],
            $bmi < 25 => ['good', 'وزن طبیعی'],
            $bmi < 30 => ['warn', 'اضافه‌وزن'],
            default => ['bad', 'چاقی'],
        };
    }

    /** @return array{0:string,1:string} */
    private function fatStatus(?float $pbf, bool $male): array
    {
        if ($pbf === null) {
            return ['good', '—'];
        }
        [$lo, $hi] = $male ? [10, 20] : [18, 28];

        return match (true) {
            $pbf < $lo => ['warn', 'کمتر از حد طبیعی'],
            $pbf <= $hi => ['good', 'در محدودهٔ طبیعی'],
            $pbf <= $hi + 7 => ['warn', 'بالاتر از طبیعی'],
            default => ['bad', 'خیلی بالا'],
        };
    }

    /** @return array{0:string,1:string,2:string} */
    private function visceral(?int $lvl): array
    {
        if ($lvl === null) {
            return ['good', '—', ''];
        }
        $intro = 'چربی احشایی چربی پنهانی است که دور کبد، روده و اندام‌های داخلی شکم جمع می‌شود. ';

        return match (true) {
            $lvl <= 9 => ['good', 'طبیعی', $intro.'سطح ۱ تا ۹ طبیعی است و سطح تو در این محدوده است؛ عالیه، همین‌طور نگهش دار.'],
            $lvl <= 14 => ['warn', 'بالا', $intro.'سطح ۱۰ تا ۱۴ یعنی بالاتر از حد طبیعی؛ این نوع چربی روی قند و چربی خون اثر می‌گذارد ولی خبر خوب این است که با رژیم و تحرک زود پایین می‌آید.'],
            default => ['bad', 'خیلی بالا', $intro.'سطح ۱۵ به بالا یعنی خیلی بالا و برای سلامتت مهم است؛ با برنامهٔ کلینیک قدم‌به‌قدم پایینش می‌آوریم.'],
        };
    }

    /** @return array{0:string,1:string,2:string} */
    private function water(?float $tbw, ?float $w, ?float $ffm, ?float $ecw, bool $male): array
    {
        if ($tbw === null) {
            return ['good', '—', ''];
        }
        if ($ecw !== null && $ecw > 0.39) {
            return ['warn', 'احتباس آب', 'نسبت آب خارج سلولی بالاست (احتمال ورم یا احتباس آب)؛ نمک را کم کن، آب کافی بنوش و اگر ورم داری به کلینیک بگو.'];
        }
        $expected = $ffm ? $ffm * 0.73 : null;
        $ratio = $expected ? $tbw / $expected : null;
        if ($ratio !== null && $ratio < 0.95) {
            return ['warn', 'کمتر از مطلوب', 'آب بدنت کمی پایین است؛ روزانه دست‌کم ۸ لیوان آب بنوش و از دستهٔ «آب» در صفحهٔ اول کمک بگیر.'];
        }
        $pct = $w ? $tbw / $w * 100 : null;
        if ($ratio === null && $pct !== null && $pct < ($male ? 50 : 45)) {
            return ['warn', 'کمتر از مطلوب', 'آب بدنت کمی پایین است؛ روزانه دست‌کم ۸ لیوان آب بنوش.'];
        }

        return ['good', 'متعادل', 'میزان آب بدنت متناسب با عضله‌هایت است؛ همین روال نوشیدن آب را ادامه بده.'];
    }

    private function scoreLabel(?int $score): ?string
    {
        return match (true) {
            $score === null => null,
            $score >= 80 => 'عالی',
            $score >= 70 => 'خوب',
            $score >= 60 => 'متوسط',
            default => 'نیاز به بهبود',
        };
    }

    private function f(mixed $v): ?float
    {
        return $v === null || $v === '' ? null : round((float) $v, 1);
    }

    private function fa(int|float|string $v): string
    {
        return strtr((string) $v, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']);
    }
}
