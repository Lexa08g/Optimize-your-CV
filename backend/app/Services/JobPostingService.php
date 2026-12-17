<?php

namespace App\Services;

use App\Models\JobPosting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class JobPostingService
{
    /**
     * @param  array{search?: ?string, input_method?: ?string, per_page?: int}  $filters
     */
    public function listForWorkspace(string $workspaceId, array $filters = []): LengthAwarePaginator
    {
        $query = JobPosting::query()
            ->where('workspace_id', $workspaceId)
            ->latest('created_at');

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('job_title', 'like', "%{$term}%")
                    ->orWhere('company_name', 'like', "%{$term}%")
                    ->orWhere('location', 'like', "%{$term}%");
            });
        }

        if (! empty($filters['input_method']) && in_array($filters['input_method'], ['url', 'manual'], true)) {
            $query->where('input_method', $filters['input_method']);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 50);

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(string $workspaceId, array $data): JobPosting
    {
        $sourceUrl = ! empty($data['source_url']) ? trim((string) $data['source_url']) : null;
        $sourceDomain = $sourceUrl ? strtolower((string) parse_url($sourceUrl, PHP_URL_HOST)) : null;
        $inputMethod = $data['input_method'] ?? ($sourceUrl ? 'url' : 'manual');

        return JobPosting::create([
            'workspace_id' => $workspaceId,
            'input_method' => $inputMethod,
            'source_url' => $sourceUrl,
            'source_domain' => $sourceDomain,
            'job_title' => $data['job_title'],
            'company_name' => $data['company_name'] ?? null,
            'location' => $data['location'] ?? null,
            'employment_type' => $data['employment_type'] ?? null,
            'job_description' => $data['job_description'],
            'job_responsibilities' => $data['job_responsibilities'] ?? null,
            'required_skills' => $data['required_skills'] ?? [],
            'preferred_skills' => $data['preferred_skills'] ?? [],
            'qualifications' => $data['qualifications'] ?? null,
            'work_experience_requirements' => $data['work_experience_requirements'] ?? null,
            'education_requirements' => $data['education_requirements'] ?? null,
            'extraction_status' => $data['extraction_status'] ?? ($inputMethod === 'url' ? 'extracted' : 'manual'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(JobPosting $jobPosting, array $data): JobPosting
    {
        if (array_key_exists('source_url', $data)) {
            $sourceUrl = ! empty($data['source_url']) ? trim((string) $data['source_url']) : null;
            $data['source_url'] = $sourceUrl;
            $data['source_domain'] = $sourceUrl ? strtolower((string) parse_url($sourceUrl, PHP_URL_HOST)) : null;
        }

        $jobPosting->update($data);

        return $jobPosting->fresh();
    }

    public function delete(JobPosting $jobPosting): void
    {
        $jobPosting->delete();
    }
}
