<?php

namespace AdminPhp\Database\Factories;

use AdminPhp\Enums\UserRole;
use AdminPhp\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'role' => UserRole::Admin,
        ];
    }

    public function editor(): static
    {
        return $this->state(['role' => UserRole::Editor]);
    }

    /**
     * Invited, but has not chosen a password yet.
     */
    public function invited(): static
    {
        return $this->state(['password' => null]);
    }

    /**
     * Asked for a code after the password; two recovery codes are left.
     */
    public function withTwoFactor(): static
    {
        return $this->state([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => [hash('sha256', 'AAAAABBBBB'), hash('sha256', 'CCCCCDDDDD')],
            'two_factor_enabled_at' => now(),
        ]);
    }

    public function deactivated(): static
    {
        return $this->state(['deactivated_at' => now()]);
    }
}
