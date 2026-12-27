<?php

namespace Database\Factories;

use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Models\Protocol;
use App\Models\ResearchCategory;
use App\Models\Researcher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Protocol>
 */
class ProtocolFactory extends Factory
{
    public function definition(): array
    {
        return [
            'protocol_code' => 'WMSU-REOC-' . now()->format('Y') . '-' . fake()->unique()->numerify('####'),
            'reoc_code' => null,
            'researcher_id' => Researcher::factory(),
            'research_category_id' => null,
            'project_type' => 'Course Requirement',
            'category_name_snapshot' => 'Undergraduate Thesis',
            'category_fee_snapshot' => 300.00,
            'research_type' => 'Quantitative Survey',
            'study_title' => fake()->sentence(10),
            'adviser_name' => 'Prof. ' . fake()->name(),
            'status' => ProtocolStatus::PendingIntake,
            'review_type' => ReviewType::Unassigned,
            'or_status' => OrStatus::Unsubmitted,
            'cv_status' => 'pending',
            'current_revision_round' => 0,
        ];
    }

    public function withStatus(ProtocolStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function withReviewType(ReviewType $type): static
    {
        return $this->state(fn () => ['review_type' => $type]);
    }

    public function forCategory(ResearchCategory $category): static
    {
        return $this->state(fn () => [
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
        ]);
    }
}
