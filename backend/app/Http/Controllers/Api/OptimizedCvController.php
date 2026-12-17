<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\OptimizeCvRequest;
use App\Http\Requests\Ai\UpdateOptimizedCvRequest;
use App\Http\Resources\OptimizedCvResource;
use App\Models\CvAnalysis;
use App\Models\OptimizedCv;
use App\Services\CvOptimizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\Response;

class OptimizedCvController extends Controller
{
    public function __construct(
        private readonly CvOptimizationService $optimizationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');

        $items = OptimizedCv::query()
            ->where('workspace_id', $workspaceId)
            ->with(['cvDocument', 'jobPosting'])
            ->latest('updated_at')
            ->get();

        return response()->json([
            'data' => OptimizedCvResource::collection($items),
        ]);
    }

    public function storeFromAnalysis(OptimizeCvRequest $request, CvAnalysis $cvAnalysis): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        $this->assertWorkspace($request, $cvAnalysis->workspace_id);

        $optimized = $this->optimizationService->optimizeFromAnalysis(
            workspaceId: $workspaceId,
            analysis: $cvAnalysis,
            selectedRecommendationInputs: $request->validated('selected_recommendations', []),
            aiConfig: $this->extractAiConfig($request)
        );

        return response()->json([
            'message' => 'CV teroptimasi berhasil dibuat.',
            'data' => new OptimizedCvResource($optimized),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, OptimizedCv $optimizedCv): JsonResponse
    {
        $this->assertWorkspace($request, $optimizedCv->workspace_id);
        $optimizedCv->load(['cvDocument', 'jobPosting', 'analysis']);

        return response()->json([
            'data' => new OptimizedCvResource($optimizedCv),
        ]);
    }

    public function update(UpdateOptimizedCvRequest $request, OptimizedCv $optimizedCv): JsonResponse
    {
        $this->assertWorkspace($request, $optimizedCv->workspace_id);

        $updated = $this->optimizationService->update(
            optimizedCv: $optimizedCv,
            data: $request->validated()
        );

        return response()->json([
            'message' => 'CV tersimpan.',
            'data' => new OptimizedCvResource($updated),
        ]);
    }

    public function destroy(Request $request, OptimizedCv $optimizedCv): JsonResponse
    {
        $this->assertWorkspace($request, $optimizedCv->workspace_id);
        $optimizedCv->delete();

        return response()->json([
            'message' => 'CV teroptimasi dihapus.',
        ]);
    }

    public function exportPdf(Request $request, OptimizedCv $optimizedCv): HttpResponse
    {
        $this->assertWorkspace($request, $optimizedCv->workspace_id);

        return $this->optimizationService->exportAtsPdf($optimizedCv);
    }

    /**
     * @return array{api_key: ?string, provider: ?string, base_url: ?string}
     */
    private function extractAiConfig(Request $request): array
    {
        $apiKey = $request->header('X-Ai-Api-Key') ?: $request->header('X-Gemini-Api-Key');
        $provider = $request->header('X-Ai-Provider');
        $baseUrl = $request->header('X-Ai-Base-Url');

        return [
            'api_key' => is_string($apiKey) && trim($apiKey) !== '' ? trim($apiKey) : null,
            'provider' => is_string($provider) && trim($provider) !== '' ? trim($provider) : null,
            'base_url' => is_string($baseUrl) && trim($baseUrl) !== '' ? trim($baseUrl) : null,
        ];
    }

    private function assertWorkspace(Request $request, string $resourceWorkspaceId): void
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        abort_if($resourceWorkspaceId !== $workspaceId, Response::HTTP_FORBIDDEN, 'Akses ditolak untuk workspace ini.');
    }
}
