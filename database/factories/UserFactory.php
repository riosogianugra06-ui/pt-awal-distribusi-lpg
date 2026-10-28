<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => fake()->randomElement(['admin', 'supir', 'pemilik']),
            'no_telepon' => '62'.fake()->numerify('8##########'),
            'status' => 'aktif',
            'remember_token' => Str::random(10),
        ];
    }

    /** Akun dengan peran admin. */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'admin']);
    }

    /** Akun dengan peran supir. */
    public function supir(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'supir']);
    }

    /** Akun dengan peran pemilik. */
    public function pemilik(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'pemilik']);
    }

    /** Akun berstatus nonaktif. */
    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'nonaktif']);
    }
}
