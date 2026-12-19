<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OllamaAiUsageLog extends Model
{
    public $timestamps = false;

    protected $table = 'ollama_ai_usage_logs';

    protected $fillable = [
        'user_id',
        'lesson_id',
        'request_id',
        'model',
        'stage',
        'input_tokens',
        'output_tokens',
        'num_ctx',
        'context_chars',
        'chunks_sent',
        'latency_ms',
        'status',
        'outcome',
        'is_test',
        'is_demo',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'num_ctx' => 'integer',
            'context_chars' => 'integer',
            'chunks_sent' => 'integer',
            'latency_ms' => 'integer',
            'is_test' => 'boolean',
            'is_demo' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
