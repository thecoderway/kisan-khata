<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform-admin:create';

    protected $description = 'Create or promote a verified Kisan Khata platform administrator';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Platform admin name'));
        $email = mb_strtolower(trim((string) $this->ask('Platform admin email')));
        $password = (string) $this->secret('Password (minimum 12 characters)');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', Password::min(12)->letters()->numbers()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'shop_id' => null,
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => User::ROLE_PLATFORM_OWNER,
            'preferred_language' => 'hi',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->save();

        $this->info('Platform administrator created successfully.');

        return self::SUCCESS;
    }
}
