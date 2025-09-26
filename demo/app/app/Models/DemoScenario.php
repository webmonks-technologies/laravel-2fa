<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DemoScenario extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'category',
        'difficulty_level',
        'estimated_duration',
        'features_demonstrated',
        'prerequisites',
        'order',
        'is_active',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'features_demonstrated' => 'array',
        'prerequisites' => 'array',
        'is_active' => 'boolean',
        'order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Scope for active scenarios
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for scenarios by category
     */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Get difficulty level label
     */
    public function getDifficultyLevelLabelAttribute(): string
    {
        return match ($this->difficulty_level) {
            1 => 'Beginner',
            2 => 'Intermediate',
            3 => 'Advanced',
            4 => 'Expert',
            default => 'Unknown'
        };
    }
}