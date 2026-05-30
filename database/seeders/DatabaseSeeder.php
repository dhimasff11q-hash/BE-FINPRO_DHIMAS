<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Seed Roles
        $adminRole = Role::create(['name' => Role::ADMIN]);
        $workerRole = Role::create(['name' => Role::WORKER]);

        // 2. Seed Users
        $admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin SIFcreative',
            'email' => 'admin@sifcreative.com',
            'password' => Hash::make('12345678'),
            'is_active' => true,
        ]);

        $worker1 = User::create([
            'role_id' => $workerRole->id,
            'name' => 'Worker Creative 1',
            'email' => 'worker1@sifcreative.com',
            'password' => Hash::make('12345678'),
            'is_active' => true,
        ]);

        $worker2 = User::create([
            'role_id' => $workerRole->id,
            'name' => 'Worker Creative 2',
            'email' => 'worker2@sifcreative.com',
            'password' => Hash::make('12345678'),
            'is_active' => true,
        ]);

        // 3. Seed Projects
        $project1 = Project::create([
            'name' => 'Social Media Content May',
            'client_name' => 'Brand Shopee A',
            'status_checking' => 'pending',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
        ]);

        $project2 = Project::create([
            'name' => 'Tiktok Video Campaign',
            'client_name' => 'Brand Tokopedia B',
            'status_checking' => 'acc',
            'start_date' => '2026-05-10',
            'end_date' => '2026-06-15',
        ]);

        // Attach Workers to Projects
        $project1->workers()->attach([$worker1->id, $worker2->id]);
        $project2->workers()->attach([$worker1->id]);

        // 4. Seed Tasks
        Task::create([
            'project_id' => $project1->id,
            'assigned_to' => $worker1->id,
            'title' => 'Design Carousel Instagram',
            'description' => 'Design 5 pages carousel post for product introduction',
            'status' => 'completed',
            'priority' => 'high',
            'deadline' => '2026-05-25 18:00:00',
            'category' => 'carousel',
            'has_voiceover' => false,
            'reference_link' => 'https://instagram.com',
            'caption' => 'Introductory Carousel Post',
            'progress_percentage' => 100,
        ]);

        Task::create([
            'project_id' => $project1->id,
            'assigned_to' => $worker1->id,
            'title' => 'Record Tiktok Voiceover',
            'description' => 'Record standard voiceover for product launch',
            'status' => 'in_progress',
            'priority' => 'medium',
            'deadline' => '2026-05-28 18:00:00',
            'category' => 'tiktok',
            'has_voiceover' => true,
            'reference_link' => null,
            'caption' => 'Voiceover script inside...',
            'progress_percentage' => 50,
        ]);

        Task::create([
            'project_id' => $project1->id,
            'assigned_to' => $worker2->id,
            'title' => 'Edit Video Product Promotion',
            'description' => 'Edit the raw videos using Capcut or Premiere',
            'status' => 'completed',
            'priority' => 'urgent',
            'deadline' => '2026-05-26 12:00:00',
            'category' => 'video',
            'has_voiceover' => false,
            'reference_link' => null,
            'caption' => 'Product Promotion video draft',
            'progress_percentage' => 100,
        ]);
    }
}
