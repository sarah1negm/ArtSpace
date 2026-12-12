<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateUser extends Command
{
    protected $signature = 'artspace:create-user {username} {email} {role=accountant}';

    protected $description = 'Create an ArtSpace account with a server-assigned role';

    public function handle(): int
    {
        $username = strtolower(trim((string) $this->argument('username')));
        $email = strtolower(trim((string) $this->argument('email')));
        $role = strtolower(trim((string) $this->argument('role')));

        $validator = Validator::make(compact('username', 'email', 'role'), [
            'username' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:users,username'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'role' => ['required', Rule::in(['student', 'accountant', 'admin'])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (12–72 bytes)');
        if (strlen($password) < 12 || strlen($password) > 72) {
            $this->components->error('Password must be between 12 and 72 bytes.');

            return self::FAILURE;
        }

        $user = new User([
            'name' => Str::headline($username),
            'email' => $email,
            'password' => $password,
            'preferences' => ['theme' => 'light', 'newsletter' => false],
        ]);
        $user->username = $username;
        $user->role = $role;
        $user->preferences = ['theme' => 'light', 'newsletter' => false];
        $user->save();

        $this->components->info("Created {$role} account {$username} ({$email}).");

        return self::SUCCESS;
    }
}
