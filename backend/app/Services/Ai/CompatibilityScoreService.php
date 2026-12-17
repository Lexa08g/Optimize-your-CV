<?php

namespace App\Services\Ai;

class CompatibilityScoreService
{
    public const STATUS_WEIGHTS = [
        'SUPPORTED' => 1.0,
        'PARTIALLY SUPPORTED' => 0.55,
        'NEEDS CONFIRMATION' => 0.35,
        'NOT FOUND' => 0.0,
    ];

    /**
     * Deterministically compute a transparent, consistent CV compatibility score from matching results.
     *
     * @param  array<int, array{category: string, match_status: string}>  $matchingResults
     * @param  array<string, int>|null  $customWeights
     * @return array{
     *   compatibility_score: float,
     *   scoring_weights: array<string, int>,
     *   score_breakdown: array<string, array<string, mixed>>,
     *   methodology_note: string
     * }
     */
    public function calculate(array $matchingResults, ?array $customWeights = null): array
    {
        $defaultWeights = config('ai.scoring_weights', [
            'required_skills' => 50,
            'preferred_skills' => 20,
            'experience' => 20,
            'education_qualifications' => 10,
        ]);

        $weights = $customWeights ?? $defaultWeights;
        $grouped = [];

        foreach (array_keys($weights) as $category) {
            $grouped[$category] = [];
        }

        foreach ($matchingResults as $item) {
            $cat = $item['category'] ?? 'required_skills';
            if (! array_key_exists($cat, $grouped)) {
                $cat = 'required_skills';
            }
            $grouped[$cat][] = $item;
        }

        // Re-normalize weights across categories that actually have requirements
        $activeWeightSum = 0;
        foreach ($weights as $category => $weight) {
            if (count($grouped[$category]) > 0) {
                $activeWeightSum += $weight;
            }
        }

        $breakdown = [];
        $totalScore = 0.0;

        foreach ($weights as $category => $baseWeight) {
            $items = $grouped[$category];
            $total = count($items);
            $counts = [
                'SUPPORTED' => 0,
                'PARTIALLY SUPPORTED' => 0,
                'NEEDS CONFIRMATION' => 0,
                'NOT FOUND' => 0,
            ];

            $earned = 0.0;
            foreach ($items as $item) {
                $status = strtoupper((string) ($item['match_status'] ?? 'NOT FOUND'));
                if (! array_key_exists($status, self::STATUS_WEIGHTS)) {
                    $status = 'NOT FOUND';
                }
                $counts[$status]++;
                $earned += self::STATUS_WEIGHTS[$status];
            }

            $effectiveWeight = ($activeWeightSum > 0 && $total > 0)
                ? round(($baseWeight / $activeWeightSum) * 100, 2)
                : 0.0;

            $categoryScore = $total > 0 ? round(($earned / $total) * 100, 2) : null;
            $weightedContribution = ($categoryScore !== null && $effectiveWeight > 0)
                ? round(($categoryScore * $effectiveWeight) / 100, 2)
                : 0.0;

            $totalScore += $weightedContribution;

            $breakdown[$category] = [
                'base_weight' => $baseWeight,
                'effective_weight' => $effectiveWeight,
                'total_requirements' => $total,
                'supported' => $counts['SUPPORTED'],
                'partially_supported' => $counts['PARTIALLY SUPPORTED'],
                'needs_confirmation' => $counts['NEEDS CONFIRMATION'],
                'not_found' => $counts['NOT FOUND'],
                'category_score' => $categoryScore,
                'weighted_contribution' => $weightedContribution,
            ];
        }

        return [
            'compatibility_score' => round(min(100, max(0, $totalScore)), 2),
            'scoring_weights' => $weights,
            'score_breakdown' => $breakdown,
            'methodology_note' => 'Skor dihitung secara deterministik dari kecocokan bukti CV terhadap persyaratan lowongan (SUPPORTED=100%, PARTIALLY SUPPORTED=55%, NEEDS CONFIRMATION=35%, NOT FOUND=0%) sesuai bobot kategori. Skor ini merupakan indikator kecocokan informasi pada CV, bukan probabilitas diterima bekerja.',
        ];
    }
}
