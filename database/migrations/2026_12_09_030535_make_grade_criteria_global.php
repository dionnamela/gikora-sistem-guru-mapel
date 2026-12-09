<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $criterionNames = DB::table('grade_criteria')
            ->select('name')
            ->distinct()
            ->pluck('name');

        foreach ($criterionNames as $name) {
            $canonicalId = DB::table('grade_criteria')
                ->where('name', $name)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->value('id');

            DB::table('grade_criteria')
                ->where('name', $name)
                ->where('id', '!=', $canonicalId)
                ->delete();
        }

        Schema::table('grade_criteria', function (Blueprint $table): void {
            $table->dropForeign(['class_group_id']);
            $table->dropUnique('grade_criteria_class_group_id_name_unique');
            $table->dropColumn('class_group_id');
            $table->unique('name');
        });

        $defaultCriterion = DB::table('grade_criteria')
            ->where('name', 'Nilai Tugas')
            ->first();

        if ($defaultCriterion === null) {
            DB::table('grade_criteria')->insert([
                'name' => 'Nilai Tugas',
                'weight' => 0,
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('grade_criteria')
            ->where('id', $defaultCriterion->id)
            ->update(['is_default' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('grade_criteria', function (Blueprint $table): void {
            $table->dropUnique('grade_criteria_name_unique');
            $table->foreignId('class_group_id')
                ->nullable()
                ->constrained()
                ->cascadeOnDelete();
        });

        $classGroupIds = DB::table('class_groups')
            ->orderBy('id')
            ->pluck('id');

        if ($classGroupIds->isNotEmpty()) {
            $criteria = DB::table('grade_criteria')
                ->orderBy('id')
                ->get();

            foreach ($criteria as $criterion) {
                foreach ($classGroupIds as $index => $classGroupId) {
                    $attributes = [
                        'class_group_id' => $classGroupId,
                        'name' => $criterion->name,
                        'weight' => $criterion->weight,
                        'is_default' => $criterion->is_default,
                        'updated_at' => now(),
                    ];

                    if ($index === 0) {
                        DB::table('grade_criteria')
                            ->where('id', $criterion->id)
                            ->update($attributes);

                        continue;
                    }

                    DB::table('grade_criteria')->insert([
                        ...$attributes,
                        'created_at' => $criterion->created_at,
                    ]);
                }
            }
        }

        Schema::table('grade_criteria', function (Blueprint $table): void {
            $table->unique(['class_group_id', 'name']);
        });
    }
};
