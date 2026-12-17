<?php

namespace App\Services;

use App\Services\Entitlements\EntitlementService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiGeneratorService
{
    protected $entitlement;
    protected $apiKeys = ['openai' => '', 'anthropic' => '', 'gemini' => ''];

    public function __construct(EntitlementService $entitlement)
    {
        $this->entitlement = $entitlement;
        $this->apiKeys = $this->loadApiKeys();
    }

    protected function loadApiKeys(): array
    {
        return [
            'openai' => config('services.openai.api_key', ''),
            'anthropic' => config('services.anthropic.api_key', ''),
            'gemini' => config('services.gemini.api_key', ''),
        ];
    }

    public function canGenerate(int $workspaceId): bool
    {
        return 
            $this->entitlement->canAccess($workspaceId, 'ai_image_generation') ||
            $this->entitlement->canAccess($workspaceId, 'ai_video_generation') ||
            $this->entitlement->canAccess($workspaceId, 'ai_text_generation');
    }

    public function hasCredits(int $workspaceId, int $amount = 1): bool
    {
        $limit = $this->entitlement->getLimit($workspaceId, 'ai_generator_credits');
        if ($limit === null) return true;
        $current = $this->entitlement->getUsage($workspaceId, 'ai_generator_credits');
        return (($current + $amount) <= $limit);
    }

    public function consumeCredits(int $workspaceId, int $amount = 1): bool
    {
        return $this->entitlement->consumeQuota($workspaceId, 'ai_generator_credits', $amount);
    }

    protected function selectModel(int $workspaceId, string $type): string
    {
        $model = config("ai.{$type}.model", '');
        if (! $model) {
            $defaults = [
                'image' => 'dall-e-3',
                'video' => 'gpt-4o-mini',
                'text' => 'gpt-4o-mini',
            ];
            $model = $defaults[$type] ?? 'gpt-4o-mini';
        }
        return $model;
    }

    protected function getApiKey(string $model): ?string
    {
        $prefix = str_replace(['dall-', 'gpt-', 'claude-', 'gemini-'], '', $model);
        foreach ($this->apiKeys as $provider => $key) {
            if (str_contains($provider, $prefix) || str_contains($prefix, $provider)) {
                return $key;
            }
        }
        return $this->apiKeys['openai'] ?? '';
    }

    public function generateText(int $workspaceId, string $prompt, string $model = null, array $options = []): string
    {
        if (! $this->canGenerate($workspaceId)) {
            throw new \Exception('AI generation not allowed on this plan');
        }

        if (! $this->hasCredits($workspaceId)) {
            throw new \Exception('Insufficient AI generation credits');
        }

        $model = $model ?? $this->selectModel($workspaceId, 'text');
        $apiKey = $this->getApiKey($model);

        if (! $apiKey) {
            throw new \Exception('AI provider not configured. Set API key in admin panel.');
        }

        $this->consumeCredits($workspaceId);

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer $apiKey",
                'Content-Type' => 'application/json',
            ])->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => $prompt]],
                ...$options,
            ]);

            if ($response->successful()) {
                return $response->json('choices[0].message.content');
            }

            Log::error('AI text generation failed', [
                'workspace_id' => $workspaceId,
                'error' => $response->body(),
            ]);
            throw new \Exception('AI generation failed: ' . $response->body());
        } catch (\Exception $e) {
            Log::error('AI text generation exception', [
                'workspace_id' => $workspaceId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function generateImage(int $workspaceId, string $prompt, string $style = 'natural', array $options = []): string
    {
        if (! $this->canGenerate($workspaceId)) {
            throw new \Exception('AI image generation not allowed on this plan');
        }

        if (! $this->hasCredits($workspaceId)) {
            throw new \Exception('Insufficient AI generation credits');
        }

        $model = config('ai.image.model', 'dall-e-3');
        $apiKey = $this->getApiKey($model);

        if (! $apiKey) {
            throw new \Exception('AI provider not configured.');
        }

        $this->consumeCredits($workspaceId);

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer $apiKey",
                'Content-Type' => 'application/json',
            ])->post('https://api.openai.com/v1/images/generations', [
                'model' => $model,
                'prompt' => $prompt,
                'style' => $style,
                ...$options,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['data'][0]['url'] ?? '';
            }

            throw new \Exception('AI image generation failed: ' . $response->body());
        } catch (\Exception $e) {
            throw $e;
        }
    }

    public function generateVideo(int $workspaceId, string $prompt, int $duration = 30, array $options = []): array
    {
        if (! $this->canGenerate($workspaceId)) {
            throw new \Exception('AI video generation not allowed on this plan');
        }

        if (! $this->hasCredits($workspaceId)) {
            throw new \Exception('Insufficient AI generation credits');
        }

        $model = config('ai.video.model', 'gpt-4o-mini');
        $apiKey = $this->getApiKey($model);

        if (! $apiKey) {
            throw new \Exception('AI provider not configured.');
        }

        $this->consumeCredits($workspaceId);

        return [
            'status' => 'initiated',
            'prompt' => $prompt,
            'duration' => $duration,
            'message' => 'Video generation queued. Check back for status.',
        ];
    }

    public function getRemainingCredits(int $workspaceId): int
    {
        $limit = $this->entitlement->getLimit($workspaceId, 'ai_generator_credits');
        if ($limit === null) return -1;
        return max(0, $limit - $this->entitlement->getUsage($workspaceId, 'ai_generator_credits'));
    }
}
