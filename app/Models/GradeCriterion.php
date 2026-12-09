<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradeCriterion extends Model
{
    public const DEFAULT_CRITERIA = [
        'Nilai Tugas',
    ];

    protected $fillable = [
        'name',
        'weight',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'decimal:2',
            'is_default' => 'boolean',
        ];
    }

    public static function ensureDefaults(): void
    {
        foreach (self::DEFAULT_CRITERIA as $name) {
            self::query()->firstOrCreate(
                ['name' => $name],
                ['weight' => 0, 'is_default' => true],
            );
        }
    }

    public function scores(): HasMany
    {
        return $this->hasMany(GradeScore::class);
    }
}
