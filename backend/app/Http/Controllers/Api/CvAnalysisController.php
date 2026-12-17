<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\RunCvAnalysisRequest;
use App\Http\Resources\CvAnalysisResource;
use App\Http\Resources\UserCvDocumentResource;
use App\Models\CvAnalysis;
use App\Models\CvRecommendation;
use App\Models\JobPosting;
use App\Models\UserCvDocument;
use App\Services\CvAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CvAnalysisController extends Controller
{
    public function __construct(
        private readonly CvAnalysisService $analysisService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        $paginator = CvAnalysis::query()
            ->where('workspace_id', $workspaceId)
            ->with(['cvDocument', 'jobPosting', 'optimizedCvs'])
            ->latest('created_at')
            ->paginate($perPage);

        return response()->json([
            'data' => CvAnalysisResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(RunCvAnalysisRequest $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        $cvDocument = UserCvDocument::findOrFail($request->validated('cv_document_id'));
        $jobPosting = JobPosting::findOrFail($request->validated('job_posting_id'));

        $this->assertWorkspace($request, $cvDocument->workspace_id);
        $this->assertWorkspace($request, $jobPosting->workspace_id);

        $analysis = $this->analysisService->analyze(
            workspaceId: $workspaceId,
            cvDocument: $cvDocument,
            jobPosting: $jobPosting,
            aiConfig: $this->extractAiConfig($request)
        );

        return response()->json([
            'message' => 'Analisis kecocokan CV selesai.',
            'data' => new CvAnalysisResource($analysis),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, CvAnalysis $cvAnalysis): JsonResponse
    {
        $this->assertWorkspace($request, $cvAnalysis->workspace_id);

        $cvAnalysis->load([
            'cvDocument',
            'jobPosting',
            'jobRequirement',
            'matchingResults',
            'recommendations',
            'optimizedCvs',
        ]);

        return response()->json([
            'data' => new CvAnalysisResource($cvAnalysis),
        ]);
    }

    public function destroy(Request $request, CvAnalysis $cvAnalysis): JsonResponse
    {
        $this->assertWorkspace($request, $cvAnalysis->workspace_id);
        $cvAnalysis->delete();

        return response()->json([
            'message' => 'Riwayat analisis dihapus.',
        ]);
    }

    public function extractCvWithAi(Request $request, UserCvDocument $cvDocument): JsonResponse
    {
        $this->assertWorkspace($request, $cvDocument->workspace_id);

        $updated = $this->analysisService->extractCvWithAi(
            cvDocument: $cvDocument,
            aiConfig: $this->extractAiConfig($request)
        );

        return response()->json([
            'message' => 'Data CV berhasil diisi otomatis.',
            'data' => new UserCvDocumentResource($updated),
        ]);
    }

    public function suggestRecommendationAnswer(
        Request $request,
        CvAnalysis $cvAnalysis,
        CvRecommendation $recommendation
    ): JsonResponse {
        $this->assertWorkspace($request, $cvAnalysis->workspace_id);
        abort_if(
            $recommendation->cv_analysis_id !== $cvAnalysis->id,
            Response::HTTP_NOT_FOUND,
            'Rekomendasi tidak ditemukan pada analisis ini.'
        );

        $validated = $request->validate([
            'current_note' => ['nullable', 'string', 'max:500'],
        ]);

        $answers = $this->analysisService->suggestAnswerForRecommendation(
            analysis: $cvAnalysis,
            recommendation: $recommendation,
            currentDraft: $validated['current_note'] ?? null,
            aiConfig: $this->extractAiConfig($request)
        );

        return response()->json([
            'data' => [
                'recommendation_id' => $recommendation->id,
                'suggested_answers' => $answers,
            ],
        ]);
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
