<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin', 'teacher', 'student'] as $role) {
            $user = User::firstOrNew(['email' => $role.'@exam7.test']);

            if ($user->exists) {
                continue;
            }

            $user->name = ucfirst($role).' Demo';
            $user->role = $role;
            $user->password = Hash::make('LocalExam123!');
            $user->save();
        }
    }
}