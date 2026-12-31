<?php

namespace Database\Seeders;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Phase 15 security fix: demo accounts (password "password") are only for a new, empty
        // database. The web updater runs this seeder too, so never add them to a live site.
        if (User::query()->exists()) {
            $this->command?->warn('Users already exist - demo data not added.');

            return;
        }

        // Super Admin (no organization)
        User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@lms.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
            'organization_id' => null,
            'is_active' => true,
        ]);

        // Demo Organization
        $org = Organization::create([
            'name' => 'Demo School',
            'slug' => 'demo-school',
            'email' => 'info@demoschool.com',
            'phone' => '1234567890',
            'status' => 'active',
        ]);

        // Organization Admin
        User::create([
            'name' => 'Organization Admin',
            'email' => 'admin@demoschool.com',
            'password' => Hash::make('password'),
            'role' => 'org_admin',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        // Teacher
        User::create([
            'name' => 'John Teacher',
            'email' => 'teacher@demoschool.com',
            'password' => Hash::make('password'),
            'role' => 'teacher',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        // Student
        User::create([
            'name' => 'Jane Student',
            'email' => 'student@demoschool.com',
            'password' => Hash::make('password'),
            'role' => 'student',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
    }
}
