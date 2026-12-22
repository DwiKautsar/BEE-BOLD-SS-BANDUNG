<?php

namespace Database\Seeders;

use App\Models\AgeProgram;
use Illuminate\Database\Seeder;

class AgeProgramSeeder extends Seeder
{
    public function run(): void
    {
        $programs = [
            ['Grassroot (U7 – U9)', 'Grassroot', 'U-7 – U-9', 'Coach Iwan', 'Pengenalan & teknik dasar', 'images/demo/community-clinic.jpg'],
            ['Grassroot (U10 – U12)', 'Grassroot', 'U-10 – U-12', 'Coach Asep', 'Penguatan teknik & koordinasi', 'images/demo/training-drills.jpg'],
            ['Youth (U13)', 'Youth', 'U-13', 'Coach Viali & Coach Barte', 'Transisi taktik', 'images/demo/tactics-workshop.jpg'],
            ['Youth (U14)', 'Youth', 'U-14', 'Coach Vian', 'Pemantapan taktik & fisik', 'images/demo/tournament-trophy.jpg'],
            ['Youth (U15 – U16)', 'Youth', 'U-15 – U-16', 'Coach Firman', 'Persiapan kompetisi', 'images/demo/youth-action.jpg'],
            ['Youth (U17 – U20)', 'Youth', 'U-17 – U-20', 'Coach Viali', 'Pematangan performa elit', 'images/demo/team-huddle.jpg'],
        ];

        foreach ($programs as $index => [$title, $group, $ageRange, $coach, $description, $imagePath]) {
            AgeProgram::updateOrCreate(
                ['age_range' => $ageRange],
                [
                    'title' => $title,
                    'category_group' => $group,
                    'coach_name' => $coach,
                    'description' => $description,
                    'image_path' => $imagePath,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );
        }
    }
}

