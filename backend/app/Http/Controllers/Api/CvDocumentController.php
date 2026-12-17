<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cv\UpdateCvRequest;
use App\Http\Requests\Cv\UploadCvRequest;
use App\Http\Resources\UserCvDocumentResource;
use App\Models\UserCvDocument;
use App\Services\CvDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvDocumentController extends Controller
{
    public function __construct(
        private readonly CvDocumentService $cvDocumentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');

        $documents = UserCvDocument::query()
            ->where('workspace_id', $workspaceId)
            ->latest('updated_at')
            ->get();

        return response()->json([
            'data' => UserCvDocumentResource::collection($documents),
        ]);
    }

    public function store(UploadCvRequest $request): JsonResponse
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');

        $cvDocument = $this->cvDocumentService->upload(
            workspaceId: $workspaceId,
            file: $request->file('file'),
            title: $request->validated('title')
        );

        return response()->json([
            'message' => $cvDocument->extraction_status === 'parsed'
                ? 'CV berhasil diunggah dan teks berhasil diekstrak.'
                : 'CV berhasil diunggah. Gunakan tombol Isi Otomatis (AI) atau lengkapi form secara manual.',
            'data' => new UserCvDocumentResource($cvDocument),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, UserCvDocument $cvDocument): JsonResponse
    {
        $this->assertWorkspace($request, $cvDocument->workspace_id);
        $cvDocument->load('extractedData');

        return response()->json([
            'data' => new UserCvDocumentResource($cvDocument),
        ]);
    }

    public function update(UpdateCvRequest $request, UserCvDocument $cvDocument): JsonResponse
    {
        $this->assertWorkspace($request, $cvDocument->workspace_id);

        $updated = $this->cvDocumentService->update(
            cvDocument: $cvDocument,
            data: $request->validated()
        );

        return response()->json([
            'message' => 'Data CV berhasil diperbarui.',
            'data' => new UserCvDocumentResource($updated),
        ]);
    }

    public function destroy(Request $request, UserCvDocument $cvDocument): JsonResponse
    {
        $this->assertWorkspace($request, $cvDocument->workspace_id);
        $this->cvDocumentService->delete($cvDocument);

        return response()->json([
            'message' => 'Dokumen CV berhasil dihapus.',
        ]);
    }

    public function download(Request $request, UserCvDocument $cvDocument): StreamedResponse|JsonResponse
    {
        $this->assertWorkspace($request, $cvDocument->workspace_id);

        if (! Storage::disk($cvDocument->disk)->exists($cvDocument->stored_path)) {
            return response()->json([
                'message' => 'File dokumen tidak ditemukan di penyimpanan.',
            ], Response::HTTP_NOT_FOUND);
        }

        return Storage::disk($cvDocument->disk)->download(
            $cvDocument->stored_path,
            $cvDocument->original_filename
        );
    }

    private function assertWorkspace(Request $request, string $resourceWorkspaceId): void
    {
        $workspaceId = (string) $request->attributes->get('workspace_id', 'default');
        abort_if($resourceWorkspaceId !== $workspaceId, Response::HTTP_FORBIDDEN, 'Akses ditolak untuk workspace ini.');
    }
}
