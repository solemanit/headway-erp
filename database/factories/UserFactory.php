<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '01'.fake()->randomElement(['3', '5', '6', '7', '8', '9']).fake()->numerify('########'),
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UserStatus::Inactive]);
    }

    public function withPassword(string $password): static
    {
        return $this->state(fn (array $attributes) => ['password' => Hash::make($password)]);
    }

    public function withAvatar(string $path = 'avatars/avatar.jpg'): static
    {
        return $this->state(fn (array $attributes) => ['avatar_path' => $path]);
    }

    public function loggedIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'last_login_at' => now()->subHour(),
            'last_login_ip' => fake()->ipv4(),
        ]);
    }

    /**
     * Assign roles after creation (the roles must already exist, e.g. via RolesAndPermissionsSeeder).
     */
    public function withRoles(string ...$roles): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($roles));
    }

    public function superAdmin(): static
    {
        return $this->withRoles(User::SUPER_ADMIN_ROLE);
    }
}
