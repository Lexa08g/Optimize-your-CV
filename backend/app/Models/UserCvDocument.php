<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UserCvDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'title',
        'original_filename',
        'stored_path',
        'disk',
        'mime_type',
        'file_extension',
        'file_size',
        'extraction_status',
        'extraction_error',
        'raw_extracted_text',
        'is_confirmed',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_confirmed' => 'boolean',
        ];
    }

    public function extractedData(): HasOne
    {
        return $this->hasOne(CvExtractedData::class, 'cv_document_id');
    }
}
