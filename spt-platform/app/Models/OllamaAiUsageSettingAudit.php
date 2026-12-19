<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OllamaAiUsageSettingAudit extends Model
{
    public $timestamps = false;

    protected $table = 'ollama_ai_usage_setting_audits';

    protected $fillable = [
        'actor_id',
        'setting',
        'previous_value',
        'new_value',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_value' => 'integer',
            'new_value' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
