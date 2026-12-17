<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\AiGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AiGeneratorController extends Controller
{
    protected $generator;

    public function __construct(AiGeneratorService $generator)
    {
        $this->generator = $generator;
    }

    public function index(): JsonResponse
    {
        $user = auth()->user();
        $workspaceId = $user->current_workspace_id ?? $user->workspace_id;

        return response()->json([
            "can_generate" => $this->generator->canGenerate($workspaceId),
            "remaining_credits" => $this->generator->getRemainingCredits($workspaceId),
            "features" => [
                "ai_image_generation" => $this->generator->entitlement->canAccess($workspaceId, "ai_image_generation"),
                "ai_video_generation" => $this->generator->entitlement->canAccess($workspaceId, "ai_video_generation"),
                "ai_text_generation" => $this->generator->entitlement->canAccess($workspaceId, "ai_text_generation"),
            ],
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            "type" => "required|in:image,video,text",
            "prompt" => "required|string|min:3",
            "style" => "sometimes|string",
            "duration" => "sometimes|integer|min:1|max:60",
        ]);

        $user = auth()->user();
        $workspaceId = $user->current_workspace_id ?? $user->workspace_id;

        try
        {
            switch ($validated["type"])
            {
                case "image":
                    $result = $this->generator->generateImage($workspaceId, $validated["prompt"], $validated["style"] ?? "natural");
                    $type = "image";
                    break;

                case "video":
                    $result = $this->generator->generateVideo($workspaceId, $validated["prompt"], $validated["duration"] ?? 30);
                    $type = "video";
                    break;

                case "text":
                default:
                    $result = $this->generator->generateText($workspaceId, $validated["prompt"]);
                    $type = "text";
                    break;
            }

            return response()->json([
                "success" => true,
                "type" => $type,
                "result" => $result,
                "remaining_credits" => $this->generator->getRemainingCredits($workspaceId),
            ]);
        }
        catch (Exception $e)
        {
            return response()->json([
                "success" => false,
                "error" => $e->getMessage(),
                "remaining_credits" => $this->generator->getRemainingCredits($workspaceId),
                "action" => "buy_credits",
            ], 422);
        }
    }
}