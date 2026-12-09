<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        $mappings = [
            'admin@example.com' => 'admin@projectmgt.com',
            'user@example.com' => 'user@projectmgt.com',
            'sarah@example.com' => 'sarah@projectmgt.com',
        ];

        $hashedPassword = Hash::make('Password@123');
        $now = now();

        foreach ($mappings as $oldEmail => $newEmail) {
            $newExists = DB::table('users')->where('email', $newEmail)->exists();
            $oldExists = DB::table('users')->where('email', $oldEmail)->exists();

            if ($oldExists && ! $newExists) {
                DB::table('users')
                    ->where('email', $oldEmail)
                    ->update([
                        'email' => $newEmail,
                        'password' => $hashedPassword,
                        'updated_at' => $now,
                    ]);
            } elseif ($newExists) {
                DB::table('users')
                    ->where('email', $newEmail)
                    ->update([
                        'password' => $hashedPassword,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    public function down(): void
    {
        $mappings = [
            'admin@projectmgt.com' => 'admin@example.com',
            'user@projectmgt.com' => 'user@example.com',
            'sarah@projectmgt.com' => 'sarah@example.com',
        ];

        foreach ($mappings as $newEmail => $oldEmail) {
            if (DB::table('users')->where('email', $newEmail)->exists()
                && ! DB::table('users')->where('email', $oldEmail)->exists()) {
                DB::table('users')
                    ->where('email', $newEmail)
                    ->update([
                        'email' => $oldEmail,
                        'updated_at' => now(),
                    ]);
            }
        }
    }
};
