<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UNUSED_DEFAULT_CRITERIA = [
        'Nilai Ulangan Harian',
        'Nilai Ulangan Tengah Semester',
        'Nilai Ulangan Akhir Semester',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $criterionIds = DB::table('grade_criteria')
            ->where('is_default', true)
            ->whereIn('name', self::UNUSED_DEFAULT_CRITERIA)
            ->pluck('id');

        if ($criterionIds->isEmpty()) {
            return;
        }

        DB::table('grade_scores')
            ->whereIn('grade_criterion_id', $criterionIds)
            ->delete();

        DB::table('grade_criteria')
            ->whereIn('id', $criterionIds)
            ->delete();
    }

    /**
     * Restore the default criteria definitions; deleted scores cannot be restored.
     */
    public function down(): void
    {
        $now = now();
        $criteria = array_map(
            fn (string $name): array => [
                'name' => $name,
                'weight' => 0,
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::UNUSED_DEFAULT_CRITERIA,
        );

        DB::table('grade_criteria')->insertOrIgnore($criteria);
    }
};
