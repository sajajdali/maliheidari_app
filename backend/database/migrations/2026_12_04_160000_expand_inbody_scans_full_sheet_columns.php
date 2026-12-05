<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbody_scans', function (Blueprint $table) {
            $table->string('file_name', 200)->nullable()->after('image_path');
            $table->string('mime_type', 80)->nullable()->after('file_name');
            $table->decimal('height_cm', 5, 1)->nullable()->after('name_match');
            $table->unsignedTinyInteger('age')->nullable()->after('height_cm');
            $table->string('gender', 12)->nullable()->after('age');
            $table->string('scan_time', 10)->nullable()->after('scan_date');

            $table->decimal('tbw_l', 5, 2)->nullable()->after('weight_kg');
            $table->decimal('protein_kg', 5, 2)->nullable()->after('tbw_l');
            $table->decimal('minerals_kg', 5, 2)->nullable()->after('protein_kg');
            $table->decimal('ecw_ratio', 5, 3)->nullable()->after('minerals_kg');

            $table->decimal('obesity_degree', 5, 1)->nullable()->after('whr');
            $table->decimal('smi', 4, 2)->nullable()->after('obesity_degree');

            // Segmental Lean (5 regions: kg + %)
            $table->decimal('seg_lean_ra_kg', 4, 2)->nullable()->after('muscle_control_kg');
            $table->decimal('seg_lean_ra_pct', 5, 1)->nullable()->after('seg_lean_ra_kg');
            $table->decimal('seg_lean_la_kg', 4, 2)->nullable()->after('seg_lean_ra_pct');
            $table->decimal('seg_lean_la_pct', 5, 1)->nullable()->after('seg_lean_la_kg');
            $table->decimal('seg_lean_tr_kg', 4, 2)->nullable()->after('seg_lean_la_pct');
            $table->decimal('seg_lean_tr_pct', 5, 1)->nullable()->after('seg_lean_tr_kg');
            $table->decimal('seg_lean_rl_kg', 4, 2)->nullable()->after('seg_lean_tr_pct');
            $table->decimal('seg_lean_rl_pct', 5, 1)->nullable()->after('seg_lean_rl_kg');
            $table->decimal('seg_lean_ll_kg', 4, 2)->nullable()->after('seg_lean_rl_pct');
            $table->decimal('seg_lean_ll_pct', 5, 1)->nullable()->after('seg_lean_ll_kg');

            // Segmental Fat (5 regions: kg + %)
            $table->decimal('seg_fat_ra_kg', 4, 2)->nullable()->after('seg_lean_ll_pct');
            $table->decimal('seg_fat_ra_pct', 5, 1)->nullable()->after('seg_fat_ra_kg');
            $table->decimal('seg_fat_la_kg', 4, 2)->nullable()->after('seg_fat_ra_pct');
            $table->decimal('seg_fat_la_pct', 5, 1)->nullable()->after('seg_fat_la_kg');
            $table->decimal('seg_fat_tr_kg', 4, 2)->nullable()->after('seg_fat_la_pct');
            $table->decimal('seg_fat_tr_pct', 5, 1)->nullable()->after('seg_fat_tr_kg');
            $table->decimal('seg_fat_rl_kg', 4, 2)->nullable()->after('seg_fat_tr_pct');
            $table->decimal('seg_fat_rl_pct', 5, 1)->nullable()->after('seg_fat_rl_kg');
            $table->decimal('seg_fat_ll_kg', 4, 2)->nullable()->after('seg_fat_rl_pct');
            $table->decimal('seg_fat_ll_pct', 5, 1)->nullable()->after('seg_fat_ll_kg');
        });
    }

    public function down(): void
    {
        Schema::table('inbody_scans', function (Blueprint $table) {
            $table->dropColumn([
                'file_name', 'mime_type', 'height_cm', 'age', 'gender', 'scan_time',
                'tbw_l', 'protein_kg', 'minerals_kg', 'ecw_ratio', 'obesity_degree', 'smi',
                'seg_lean_ra_kg', 'seg_lean_ra_pct', 'seg_lean_la_kg', 'seg_lean_la_pct',
                'seg_lean_tr_kg', 'seg_lean_tr_pct', 'seg_lean_rl_kg', 'seg_lean_rl_pct',
                'seg_lean_ll_kg', 'seg_lean_ll_pct',
                'seg_fat_ra_kg', 'seg_fat_ra_pct', 'seg_fat_la_kg', 'seg_fat_la_pct',
                'seg_fat_tr_kg', 'seg_fat_tr_pct', 'seg_fat_rl_kg', 'seg_fat_rl_pct',
                'seg_fat_ll_kg', 'seg_fat_ll_pct',
            ]);
        });
    }
};
