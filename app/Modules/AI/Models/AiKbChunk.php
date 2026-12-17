<?php

namespace App\Modules\AI\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiKbChunk extends Model
{
    protected $table = 'ai_kb_chunks';

    protected $fillable = ['kb_id', 'document_id', 'ord', 'content', 'tokens', 'embedding'];

    protected function casts(): array
    {
        return ['tokens' => 'integer', 'ord' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(AiKbDocument::class, 'document_id');
    }

    /**\n     * Accessor for embedding - validates dimension matches knowledge base\n     */\n    public function getEmbeddingAttribute($value)\n    {\n        if (! empty($value)) {\n            $kb = $this->document?->knowledgeBase;\n            if ($kb && property_exists($kb, 'dimensions')) {\n                $expectedDim = (int) $kb->dimensions;\n                $actualDim = is_array($value) ? count($value) : 0;\n                if ($actualDim !== $expectedDim) {\n                    Log::warning(\"Embedding dimension mismatch for kb_id={$this->kb_id}\", [\n                        'expected' => $expectedDim,\n                        'actual' => $actualDim,\n                    ]);\n                }\n            }\n        }\n        return $value;\n    }\n\n    /**\n     * Mutator for embedding - validates dimension before storage\n     */\n    public function setEmbeddingAttribute($value)\n    {\n        if (! empty($value)) {\n            $kb = $this->document?->knowledgeBase;\n            if ($kb && property_exists($kb, 'dimensions')) {\n                $expectedDim = (int) $kb->dimensions;\n                $actualDim = is_array($value) ? count($value) : 0;\n                if ($actualDim !== $expectedDim) {\n                    throw new \\Exception(\"Embedding dimension mismatch: expected {$expectedDim}, got {$actualDim} for knowledge base ID {$kb->id}\");\n                }\n            }\n        }\n        $this->attributes['embedding'] = $value;\n    }\n}\n
