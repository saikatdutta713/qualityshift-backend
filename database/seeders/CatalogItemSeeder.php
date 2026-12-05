<?php

namespace Database\Seeders;

use App\Models\CatalogItem;
use Illuminate\Database\Seeder;

class CatalogItemSeeder extends Seeder
{
    /**
     * Seed default Industries, Standards, and Departments/Sections from the product brief.
     */
    public function run(): void
    {
        $items = [
            // Industries
            ['type' => 'industry', 'name' => 'Fish & Seafood', 'code' => 'FISH', 'description' => 'Seafood exporters, shrimp farms, and marine processing plants', 'sort_order' => 1],
            ['type' => 'industry', 'name' => 'Dairy', 'code' => 'DAIRY', 'description' => 'Dairy processing and milk product facilities', 'sort_order' => 2],
            ['type' => 'industry', 'name' => 'Bakery', 'code' => 'BAKERY', 'description' => 'Commercial bakeries and confectionery units', 'sort_order' => 3],
            ['type' => 'industry', 'name' => 'General Manufacturing', 'code' => 'MFG', 'description' => 'General food and packaging manufacturing', 'sort_order' => 4],

            // Standards
            ['type' => 'standard', 'name' => 'BRCGS Food Safety', 'code' => 'BRCGS', 'description' => 'BRCGS Global Standard for Food Safety', 'sort_order' => 1],
            ['type' => 'standard', 'name' => 'FSSC 22000', 'code' => 'FSSC', 'description' => 'Food Safety System Certification 22000', 'sort_order' => 2],
            ['type' => 'standard', 'name' => 'ASC Farm', 'code' => 'ASC', 'description' => 'Aquaculture Stewardship Council Farm Standard', 'sort_order' => 3],
            ['type' => 'standard', 'name' => 'BAP', 'code' => 'BAP', 'description' => 'Best Aquaculture Practices', 'sort_order' => 4],
            ['type' => 'standard', 'name' => 'SMETA / Social', 'code' => 'SMETA', 'description' => 'Sedex Members Ethical Trade Audit & Social Accountability', 'sort_order' => 5],

            // Departments / Document Sections
            ['type' => 'department', 'name' => 'Human Resources (HR)', 'code' => 'HR', 'description' => 'SOPs, legal compliance calendar, emergency management', 'sort_order' => 1],
            ['type' => 'department', 'name' => 'Quality Assurance (QA)', 'code' => 'QA', 'description' => 'Non-conformity control, quality checks, and lab records', 'sort_order' => 2],
            ['type' => 'department', 'name' => 'Management Review (MR)', 'code' => 'MR', 'description' => 'Business risk assessment and management review records', 'sort_order' => 3],
            ['type' => 'department', 'name' => 'Hygiene & Sanitation', 'code' => 'HYG', 'description' => 'Daily hygiene checklists and sanitation logs', 'sort_order' => 4],
            ['type' => 'department', 'name' => 'Maintenance', 'code' => 'MNT', 'description' => 'Preventive maintenance, breakdown register, calibration', 'sort_order' => 5],
            ['type' => 'department', 'name' => 'Store & Dispatch', 'code' => 'STR', 'description' => 'Raw material receiving, storage, and dispatch records', 'sort_order' => 6],
            ['type' => 'department', 'name' => 'Social Accountability', 'code' => 'SA', 'description' => 'Grievance, suggestion, and disciplinary procedures', 'sort_order' => 7],
            ['type' => 'department', 'name' => 'Pest Control', 'code' => 'PC', 'description' => 'Bait maps, pest control SOPs, and service reports', 'sort_order' => 8],
            ['type' => 'department', 'name' => 'Traceability', 'code' => 'TRC', 'description' => 'Batch traceability and mock recall records', 'sort_order' => 9],
        ];

        foreach ($items as $item) {
            CatalogItem::withTrashed()->updateOrCreate(
                ['type' => $item['type'], 'name' => $item['name']],
                [
                    'code' => $item['code'],
                    'description' => $item['description'],
                    'sort_order' => $item['sort_order'],
                    'is_active' => true,
                    'deleted_at' => null,
                ]
            );
        }
    }
}
