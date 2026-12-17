<?php

namespace Tests\Unit;

use App\Services\Ai\CompatibilityScoreService;
use Tests\TestCase;

class CompatibilityScoreServiceTest extends TestCase
{
    public function test_compatibility_score_is_deterministic_and_respects_documented_weights(): void
    {
        $service = new CompatibilityScoreService;

        $matching = [
            ['category' => 'required_skills', 'match_status' => 'SUPPORTED'],
            ['category' => 'required_skills', 'match_status' => 'NOT FOUND'], // 50% of 50 = 25
            ['category' => 'preferred_skills', 'match_status' => 'SUPPORTED'], // 100% of 20 = 20
            ['category' => 'experience', 'match_status' => 'PARTIALLY SUPPORTED'], // 55% of 20 = 11
            ['category' => 'education_qualifications', 'match_status' => 'SUPPORTED'], // 100% of 10 = 10
        ];

        $result1 = $service->calculate($matching);
        $result2 = $service->calculate($matching);

        $this->assertSame(66.0, $result1['compatibility_score']);
        $this->assertSame($result1['compatibility_score'], $result2['compatibility_score']);
        $this->assertSame(50, $result1['scoring_weights']['required_skills']);
        $this->assertSame(25.0, $result1['score_breakdown']['required_skills']['weighted_contribution']);
    }

    public function test_weights_renormalize_when_a_category_has_no_requirements(): void
    {
        $service = new CompatibilityScoreService;

        $matching = [
            ['category' => 'required_skills', 'match_status' => 'SUPPORTED'],
            ['category' => 'experience', 'match_status' => 'SUPPORTED'],
        ];

        $result = $service->calculate($matching);

        $this->assertSame(100.0, $result['compatibility_score']);
        $this->assertNull($result['score_breakdown']['preferred_skills']['category_score']);
    }
}
