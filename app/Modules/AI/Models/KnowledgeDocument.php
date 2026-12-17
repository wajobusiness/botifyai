<?php

namespace App\Modules\AI\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeDocument extends Model
{
    protected $table = 'knowledge_documents';

    protected $fillable = [
        'knowledge_source_id',
        'content',
        'metadata',
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'content_hash' => 'string',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class, 'knowledge_source_id');
    }

    /** 
     * Generate content hash for change detection 
     */ 
    public function getContentHashAttribute(): string
    {
        if (empty($this->content)) {
            return '';
        }
        // Use MD5 of content for hash-based dedup
        return md5($this->content);
    }
}
