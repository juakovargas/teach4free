<?php

use App\Models\User;
use App\Services\BadgeAwardingService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('teach4free:award-badges', function (): int {
    $awarded = app(BadgeAwardingService::class)->awardForAllTeachers();

    $this->info("Awarded {$awarded} new badge(s).");

    return 0;
})->purpose('Award earned Teach4Free badges from real platform activity');

Artisan::command('teach4free:create-admin {email : Email address of the administrator}', function (string $email): int {
    $email = strtolower(trim($email));

    if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
        $this->error('Enter a valid email address.');

        return 1;
    }

    $user = User::query()->where('email', $email)->first();

    if ($user) {
        if ($user->isAdmin()) {
            $this->info('This account is already an administrator.');

            return 0;
        }

        if (! $this->confirm("Give administrator access to the existing account of {$user->name}?")) {
            return 1;
        }

        $user->forceFill(['role' => User::ROLE_ADMIN])->save();
        $this->info('Administrator access granted.');

        return 0;
    }

    $name = (string) $this->ask('Name', 'Teach4Free Admin');
    $password = (string) $this->secret('Password');
    $validator = Validator::make(
        ['name' => $name, 'password' => $password, 'password_confirmation' => (string) $this->secret('Repeat the password')],
        ['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()]],
    );

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    (new User)->forceFill([
        'name' => $name,
        'email' => $email,
        'password' => $password,
        'role' => User::ROLE_ADMIN,
        'preferred_locale' => config('app.locale'),
        'timezone' => 'Europe/Madrid',
        'email_verified_at' => now(),
    ])->save();

    $this->info('Administrator created.');

    return 0;
})->purpose('Create the first administrator, or promote an existing account');
