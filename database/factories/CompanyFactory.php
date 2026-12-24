<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\State;
use App\Models\User;
use App\Services\CSOService;
use App\Services\OrganizationProvisioner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Firma przypadkowego, nowego konta — jak przed zadaniem 056, ale przez jego organizację.
            'organization_id' => fn () => OrganizationProvisioner::forOwner(User::factory()->create())->id,
            'name' => $this->faker->company(),
            'tin' => fn () => self::taxId(),
            'renae' => $this->faker->numerify('#########'),
            'street' => $this->faker->streetName(),
            'house_number' => $this->faker->buildingNumber(),
            'flat_number' => $this->faker->optional()->buildingNumber(),
            'postal_code' => $this->faker->postcode(),
            'city' => $this->faker->city(),
            'state_id' => State::factory(),
            'cso_response' => 'test',
        ];
    }

    /** Losowy NIP z poprawną cyfrą kontrolną — formularz firmy odrzuca inny (zadanie 089). */
    public static function taxId(): string
    {
        do {
            $number = fake()->unique()->numerify('5#########');
        } while (! CSOService::isValidTIN($number));

        return $number;
    }

    /**
     * Firma w organizacji konta (zakładanej, gdy konto jej nie ma) — zadanie 056 R8.
     */
    public function forUser(User $user): static
    {
        return $this->state(fn () => [
            'organization_id' => OrganizationProvisioner::forOwner($user)->id,
        ]);
    }
}
