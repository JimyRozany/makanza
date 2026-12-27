<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            ReferenceDataSeeder::class,
            PlanSeeder::class,
            NotificationTemplateSeeder::class,
            CmsSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call([
                DevUserSeeder::class,
                DevLocationSeeder::class,
                DevDemoDataSeeder::class,
            ]);
        }
    }
}
