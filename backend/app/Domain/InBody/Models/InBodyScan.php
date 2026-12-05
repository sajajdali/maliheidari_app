<?php

namespace App\Domain\InBody\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InBodyScan extends Model
{
    use SoftDeletes;

    protected $table = 'inbody_scans';

    protected $fillable = [
        'client_id', 'uploaded_by_staff_id', 'image_path', 'file_name', 'mime_type', 'device_model',
        'scan_date', 'scan_time', 'status', 'raw_values', 'confidence', 'values', 'edited_fields',
        'name_on_sheet', 'name_match', 'height_cm', 'age', 'gender',
        'weight_kg', 'tbw_l', 'protein_kg', 'minerals_kg', 'ecw_ratio',
        'smm_kg', 'bfm_kg', 'pbf', 'bmi', 'ffm_kg',
        'bmr_kcal', 'recommended_kcal', 'visceral_level', 'inbody_score', 'whr', 'obesity_degree', 'smi',
        'target_weight_kg', 'weight_control_kg', 'fat_control_kg', 'muscle_control_kg',
        'seg_lean_ra_kg', 'seg_lean_ra_pct', 'seg_lean_la_kg', 'seg_lean_la_pct',
        'seg_lean_tr_kg', 'seg_lean_tr_pct', 'seg_lean_rl_kg', 'seg_lean_rl_pct',
        'seg_lean_ll_kg', 'seg_lean_ll_pct',
        'seg_fat_ra_kg', 'seg_fat_ra_pct', 'seg_fat_la_kg', 'seg_fat_la_pct',
        'seg_fat_tr_kg', 'seg_fat_tr_pct', 'seg_fat_rl_kg', 'seg_fat_rl_pct',
        'seg_fat_ll_kg', 'seg_fat_ll_pct',
        'confirmed_by_staff_id', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'scan_date' => 'date:Y-m-d',
            'raw_values' => 'array',
            'confidence' => 'array',
            'values' => 'array',
            'edited_fields' => 'array',
            'name_match' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'uploaded_by_staff_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'confirmed_by_staff_id');
    }
}
