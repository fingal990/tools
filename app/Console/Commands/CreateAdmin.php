<?php

namespace App\Console\Commands;

use App\Enums\RolePreset;
use App\Models\Admin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('admin:create {--name= : Display name} {--email= : Sign-in email} {--password= : Password (asked for when left out)}')]
#[Description('Create an owner account for the admin panel')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $data = [
            'name' => $this->option('name') ?: $this->ask('Name'),
            'email' => $this->option('email') ?: $this->ask('Email'),
            'password' => $this->option('password') ?: $this->secret('Password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Admin::class)],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = Admin::query()->create([
            ...$data,
            'is_active' => true,
            'role_id' => RolePreset::Owner->role()->id,
        ]);

        $this->info("Owner account {$admin->email} created. Sign in at ".url(config('shop.admin_path')).'.');

        return self::SUCCESS;
    }
}
