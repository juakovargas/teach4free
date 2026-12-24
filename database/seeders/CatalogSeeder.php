<?php

namespace Database\Seeders;

use App\Models\Language;
use App\Models\TeachingCategory;
use App\Models\TeachingSubject;
use App\Services\BadgeAwardingService;
use Illuminate\Database\Seeder;

/**
 * Languages, categories, subjects and badges that a new site needs. It has no users or
 * demo content, and running it again keeps what administrators have edited.
 */
class CatalogSeeder extends Seeder
{
    public function run(BadgeAwardingService $badges): void
    {
        collect([
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_active' => true, 'sort_order' => 1],
            ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'is_active' => true, 'sort_order' => 2],
            ['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'is_active' => true, 'sort_order' => 3],
            ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'is_active' => false, 'sort_order' => 4],
            ['code' => 'pt', 'name' => 'Portuguese', 'native_name' => 'Português', 'is_active' => false, 'sort_order' => 5],
            ['code' => 'it', 'name' => 'Italian', 'native_name' => 'Italiano', 'is_active' => false, 'sort_order' => 6],
        ])->each(function (array $language): void {
            Language::firstOrCreate(
                ['code' => $language['code']],
                [
                    'name' => $language['name'],
                    'native_name' => $language['native_name'],
                    'is_active' => $language['is_active'],
                    'sort_order' => $language['sort_order'],
                ],
            );
        });

        $categories = collect([
            ['name' => 'Programming', 'slug' => 'programming', 'description' => 'Free software, web and coding help.', 'color' => '#0f766e', 'icon' => 'code', 'sort_order' => 1],
            ['name' => 'Languages', 'slug' => 'languages', 'description' => 'Conversation practice and language support.', 'color' => '#2563eb', 'icon' => 'languages', 'sort_order' => 2],
            ['name' => 'Mathematics', 'slug' => 'mathematics', 'description' => 'Math foundations and problem solving.', 'color' => '#7c3aed', 'icon' => 'calculator', 'sort_order' => 3],
            ['name' => 'Design', 'slug' => 'design', 'description' => 'Design tools, UI and creative workflows.', 'color' => '#ea580c', 'icon' => 'palette', 'sort_order' => 4],
            ['name' => 'Music', 'slug' => 'music', 'description' => 'Music theory, practice and creative help.', 'color' => '#db2777', 'icon' => 'music', 'sort_order' => 5],
            ['name' => 'Science', 'slug' => 'science', 'description' => 'Science learning and explanations.', 'color' => '#0891b2', 'icon' => 'flask', 'sort_order' => 6],
            ['name' => 'Business', 'slug' => 'business', 'description' => 'Business basics, communication and planning.', 'color' => '#475569', 'icon' => 'briefcase', 'sort_order' => 7],
            ['name' => 'Personal development', 'slug' => 'personal-development', 'description' => 'Study habits, confidence and mentoring.', 'color' => '#16a34a', 'icon' => 'sparkles', 'sort_order' => 8],
            ['name' => 'Writing', 'slug' => 'writing', 'description' => 'Writing, editing and storytelling practice.', 'color' => '#9333ea', 'icon' => 'pen-tool', 'sort_order' => 9],
            ['name' => 'Career mentoring', 'slug' => 'career-mentoring', 'description' => 'Career direction, portfolios and interview preparation.', 'color' => '#0d9488', 'icon' => 'briefcase-business', 'sort_order' => 10],
        ])->mapWithKeys(function (array $category): array {
            $model = TeachingCategory::firstOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'color' => $category['color'],
                    'icon' => $category['icon'],
                    'is_active' => true,
                    'sort_order' => $category['sort_order'],
                ],
            );

            return [$model->slug => $model];
        });

        $subjectSeed = [
            ['programming', 'Laravel', 'laravel'], ['programming', 'PHP', 'php'], ['programming', 'JavaScript', 'javascript'], ['programming', 'React', 'react'], ['programming', 'Python', 'python'], ['programming', 'Git', 'git'], ['programming', 'SQL', 'sql'],
            ['languages', 'English conversation', 'english-conversation'], ['languages', 'Spanish conversation', 'spanish-conversation'], ['languages', 'French conversation', 'french-conversation'], ['languages', 'Portuguese conversation', 'portuguese-conversation'],
            ['mathematics', 'Basic mathematics', 'basic-mathematics'], ['mathematics', 'Algebra', 'algebra'], ['mathematics', 'Statistics', 'statistics'],
            ['design', 'UI design', 'ui-design'], ['design', 'Figma', 'figma'], ['music', 'Guitar basics', 'guitar-basics'], ['science', 'Biology basics', 'biology-basics'],
            ['business', 'Business planning', 'business-planning'], ['business', 'Entrepreneurship', 'entrepreneurship'], ['business', 'Freelancing basics', 'freelancing-basics'],
            ['personal-development', 'Study habits', 'study-habits'], ['writing', 'Creative writing', 'creative-writing'], ['career-mentoring', 'Portfolio review', 'portfolio-review'],
        ];

        collect($subjectSeed)->each(function (array $subject, int $index) use ($categories): void {
            TeachingSubject::firstOrCreate(
                ['slug' => $subject[2]],
                [
                    'teaching_category_id' => $categories[$subject[0]]->id,
                    'name' => $subject[1],
                    'description' => 'Free help and practice for '.$subject[1].'.',
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ],
            );
        });

        $badges->seedDefaultBadges();
    }
}
