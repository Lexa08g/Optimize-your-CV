<?php

namespace App\Services;

use App\Models\CvExtractedData;
use App\Models\UserCvDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CvDocumentService
{
    public function __construct(
        private readonly CvDocumentParserService $parserService
    ) {}

    public function upload(string $workspaceId, UploadedFile $file, ?string $title = null): UserCvDocument
    {
        $disk = 'local';
        $extension = strtolower($file->getClientOriginalExtension());
        $originalName = $file->getClientOriginalName();
        $resolvedTitle = trim((string) $title) !== ''
            ? trim((string) $title)
            : pathinfo($originalName, PATHINFO_FILENAME);

        $directory = 'cvs/'.$workspaceId;
        $storedFilename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $storedFilename, $disk);

        if ($storedPath === false) {
            throw new \RuntimeException('Gagal menyimpan file CV ke storage.');
        }

        $absolutePath = Storage::disk($disk)->path($storedPath);
        $parsed = $this->parserService->parse($absolutePath, $extension);

        try {
            $cvDocument = DB::transaction(function () use (
                $workspaceId,
                $resolvedTitle,
                $originalName,
                $storedPath,
                $disk,
                $file,
                $extension,
                $parsed
            ): UserCvDocument {
                $cv = UserCvDocument::create([
                    'workspace_id' => $workspaceId,
                    'title' => Str::limit($resolvedTitle, 160, ''),
                    'original_filename' => Str::limit($originalName, 255, ''),
                    'stored_path' => $storedPath,
                    'disk' => $disk,
                    'mime_type' => (string) ($file->getMimeType() ?: $file->getClientMimeType()),
                    'file_extension' => $extension,
                    'file_size' => (int) $file->getSize(),
                    'extraction_status' => $parsed['status'],
                    'extraction_error' => $parsed['error'],
                    'raw_extracted_text' => $parsed['raw_text'],
                    'is_confirmed' => false,
                ]);

                $structured = $parsed['structured'];

                CvExtractedData::create([
                    'cv_document_id' => $cv->id,
                    'personal_info' => $structured['personal_info'] ?? null,
                    'professional_summary' => $structured['professional_summary'] ?? null,
                    'skill_groups' => $structured['skill_groups'] ?? [],
                    'education' => $structured['education'] ?? [],
                    'work_experience' => $structured['work_experience'] ?? [],
                    'internship_experience' => $structured['internship_experience'] ?? [],
                    'projects' => $structured['projects'] ?? [],
                    'organizations' => $structured['organizations'] ?? [],
                    'technical_skills' => $structured['technical_skills'] ?? [],
                    'soft_skills' => $structured['soft_skills'] ?? [],
                    'certifications' => $structured['certifications'] ?? [],
                    'currently_learning' => $structured['currently_learning'] ?? [],
                ]);

                return $cv;
            });
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($storedPath);
            throw $e;
        }

        return $cvDocument->load('extractedData');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(UserCvDocument $cvDocument, array $data): UserCvDocument
    {
        DB::transaction(function () use ($cvDocument, $data): void {
            $docUpdate = [];
            if (array_key_exists('title', $data)) {
                $docUpdate['title'] = $data['title'];
            }
            if (array_key_exists('is_confirmed', $data)) {
                $docUpdate['is_confirmed'] = (bool) $data['is_confirmed'];
            }
            if (! empty($docUpdate)) {
                $cvDocument->update($docUpdate);
            }

            $structuredFields = [
                'personal_info',
                'professional_summary',
                'skill_groups',
                'education',
                'work_experience',
                'internship_experience',
                'projects',
                'organizations',
                'technical_skills',
                'soft_skills',
                'certifications',
                'currently_learning',
            ];

            $extractedPayload = [];
            foreach ($structuredFields as $field) {
                if (array_key_exists($field, $data)) {
                    $extractedPayload[$field] = $data[$field];
                }
            }

            if (! empty($extractedPayload)) {
                $cvDocument->extractedData()->updateOrCreate(
                    ['cv_document_id' => $cvDocument->id],
                    $extractedPayload
                );
            }
        });

        return $cvDocument->fresh()->load('extractedData');
    }

    public function delete(UserCvDocument $cvDocument): void
    {
        $disk = $cvDocument->disk;
        $storedPath = $cvDocument->stored_path;

        $cvDocument->delete();

        if ($storedPath && Storage::disk($disk)->exists($storedPath)) {
            Storage::disk($disk)->delete($storedPath);
        }
    }
}
