<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'scan_uuid', 'user_id', 'target_type', 'target_id', 'meal_time', 'photo_url', 'image_name',
    'food_name_detected', 'notes', 'user_notes', 'recommendation_status', 'composition_details',
    'calories_kcal', 'protein_g', 'fat_g', 'carbs_g', 'fiber_g', 'iron_mg', 'calcium_mg',
    'water_g', 'ash_g', 'phosphorus_mg', 'sodium_mg', 'potassium_mg', 'copper_mg', 'zinc_mg', 'vit_b1_mg', 'bdd_persen',
    'scan_total_latency_ms'
])]
class FoodLog extends Model
{
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'meal_time' => 'datetime',
            'composition_details' => 'array',
            'scan_total_latency_ms' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function ragAuditLogs(): HasMany
    {
        return $this->hasMany(RagAuditLog::class, 'food_log_id');
    }
}
