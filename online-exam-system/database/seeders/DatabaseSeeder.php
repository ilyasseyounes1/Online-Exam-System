<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // EXAM-22: demo groups and accounts for every role.
        $this->call(DemoSeeder::class);
    }
}
