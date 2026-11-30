<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalysis extends Model
{
    public const SCOPE_CUMULATIVE_LR = 'CUMULATIVE_LR';

    public $timestamps = false;

    protected $table = 'ai_analysis';

    protected $primaryKey = 'analysis_id';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attempt_id',
        'skill_id',
        'strengths',
        'weaknesses',
        'recommendations',
        'model_name',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strengths' => 'array',
            'weaknesses' => 'array',
            'recommendations' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TestAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TestAttempt::class, 'attempt_id', 'attempt_id');
    }
}
