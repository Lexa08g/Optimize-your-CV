<?php

namespace App\Http\Resources;

use App\Models\UserCvDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserCvDocument
 */
class UserCvDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'original_filename' => $this->original_filename,
            'mime_type' => $this->mime_type,
            'file_extension' => $this->file_extension,
            'file_size' => $this->file_size,
            'extraction_status' => $this->extraction_status,
            'extraction_error' => $this->extraction_error,
            'raw_extracted_text' => $this->when(
                $this->relationLoaded('extractedData'),
                $this->raw_extracted_text
            ),
            'is_confirmed' => $this->is_confirmed,
            'extracted_data' => new CvExtractedDataResource($this->whenLoaded('extractedData')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
