<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantUsage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['outcome', 'http_status', 'prompt_tokens', 'output_tokens', 'model'];
}
