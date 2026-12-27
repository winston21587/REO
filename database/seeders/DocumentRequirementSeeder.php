<?php

namespace Database\Seeders;

use App\Models\DocumentRequirement;
use Illuminate\Database\Seeder;

class DocumentRequirementSeeder extends Seeder
{
    public function run(): void
    {
        $requirements = [
            [
                'slug' => 'application-form',
                'name' => 'Application Form (FR.002)',
                'description' => 'Signed WMSU REO Ethics Review Application Form.',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'research-protocol',
                'name' => 'Research Protocol / Proposal',
                'description' => 'Full study protocol including methodology, participant recruitment, and ethical considerations.',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'technical-clearance',
                'name' => 'Technical Review Clearance',
                'description' => 'Department or college technical review endorsement / clearance certificate.',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 3,
            ],
            [
                'slug' => 'data-collection-instruments',
                'name' => 'Data Collection Instruments',
                'description' => 'Questionnaires, interview guides, observation checklists, or test instruments.',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 4,
            ],
            [
                'slug' => 'informed-consent',
                'name' => 'Informed Consent / Assent Form',
                'description' => 'Participant informed consent and/or parental consent & assent documents.',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 5,
            ],
            [
                'slug' => 'curriculum-vitae',
                'name' => 'Curriculum Vitae (Principal Investigator)',
                'description' => 'Updated CV of the principal investigator (used by Secretariat for classification verification; restricted from blind reviewers).',
                'file_type' => 'PDF',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => false,
                'is_downloadable_for_reviewer' => false,
                'sort_order' => 6,
            ],
            [
                'slug' => 'study-protocol-assessment-form',
                'name' => 'Study Protocol Assessment Form (FR.004)',
                'description' => 'Editable Word assessment form for ethics reviewers.',
                'file_type' => 'Word',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 7,
            ],
            [
                'slug' => 'informed-consent-assessment-form',
                'name' => 'Informed Consent Assessment Form (FR.005)',
                'description' => 'Editable Word informed consent assessment form.',
                'file_type' => 'Word',
                'is_mandatory' => true,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 8,
            ],
            [
                'slug' => 'exempt-review-assessment-form',
                'name' => 'Exempt Review Assessment Form (FR.006)',
                'description' => 'Editable Word form if requesting Exempt Review assessment.',
                'file_type' => 'Word',
                'is_mandatory' => false,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 9,
            ],
            [
                'slug' => 'official-receipt',
                'name' => 'Official Receipt (OR)',
                'description' => 'Scanned copy or clear photograph of the WMSU Cashier Official Receipt (Secretariat verification only).',
                'file_type' => 'PDF,Others',
                'is_mandatory' => false,
                'is_multiple' => false,
                'is_viewable_for_reviewer' => false,
                'is_downloadable_for_reviewer' => false,
                'sort_order' => 10,
            ],
            [
                'slug' => 'supplementary-documents',
                'name' => 'Supplementary Documents',
                'description' => 'Permits, NCIP clearances, MOA/MOU, recruitment posters, or other supporting files.',
                'file_type' => 'Others',
                'is_mandatory' => false,
                'is_multiple' => true,
                'is_viewable_for_reviewer' => true,
                'is_downloadable_for_reviewer' => true,
                'sort_order' => 11,
            ],
        ];

        foreach ($requirements as $req) {
            DocumentRequirement::updateOrCreate(
                ['slug' => $req['slug']],
                array_merge($req, ['is_active' => true])
            );
        }
    }
}
