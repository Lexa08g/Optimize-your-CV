<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\JobPosting\ExtractJobPostingUrlRequest;
use App\Http\Requests\JobPosting\StoreJobPostingRequest;
use App\Http\Requests\JobPosting\UpdateJobPostingRequest;
use App\Http\Resources\JobPostingResource;
use App\Models\JobPosting;
use App\Services\JobPostingExtractorService;
use App\Services\JobPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JobPostingController extends Controller
{
    public function __construct(
        private readonly JobPostingService $jobPostingService,
        private readonly JobPostingExtractorService $extractorService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');

        $paginator = $this->jobPostingService->listForWorkspace($workspaceId, [
            'search' => $request->query('search'),
            'input_method' => $request->query('input_method'),
            'per_page' => $request->query('per_page', 15),
        ]);

        return response()->json([
            'data' => JobPostingResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function extractUrl(ExtractJobPostingUrlRequest $request): JsonResponse
    {
        $extracted = $this->extractorService->extractFromUrl($request->validated('url'));

        return response()->json([
            'message' => $extracted['warning']
                ? 'Ekstraksi sebagian berhasil. Silakan tinjau dan lengkapi sebelum menyimpan.'
                : 'Informasi lowongan berhasil diambil.',
            'data' => $extracted,
        ]);
    }

    public function store(StoreJobPostingRequest $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');

        $jobPosting = $this->jobPostingService->create(
            workspaceId: $workspaceId,
            data: $request->validated()
        );

        return response()->json([
            'message' => 'Lowongan berhasil disimpan.',
            'data' => new JobPostingResource($jobPosting),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, JobPosting $jobPosting): JsonResponse
    {
        $this->assertWorkspace($request, $jobPosting->workspace_id);

        return response()->json([
            'data' => new JobPostingResource($jobPosting),
        ]);
    }

    public function update(UpdateJobPostingRequest $request, JobPosting $jobPosting): JsonResponse
    {
        $this->assertWorkspace($request, $jobPosting->workspace_id);

        $updated = $this->jobPostingService->update(
            jobPosting: $jobPosting,
            data: $request->validated()
        );

        return response()->json([
            'message' => 'Lowongan berhasil diperbarui.',
            'data' => new JobPostingResource($updated),
        ]);
    }

    public function destroy(Request $request, JobPosting $jobPosting): JsonResponse
    {
        $this->assertWorkspace($request, $jobPosting->workspace_id);
        $this->jobPostingService->delete($jobPosting);

        return response()->json([
            'message' => 'Lowongan berhasil dihapus.',
        ]);
    }

    private function assertWorkspace(Request $request, string $resourceWorkspaceId): void
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        abort_if($resourceWorkspaceId !== $workspaceId, Response::HTTP_FORBIDDEN, 'Akses ditolak untuk workspace ini.');
    }
}
