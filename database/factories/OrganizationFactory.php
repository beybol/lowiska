<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Organizacja bez członków. Organizację z właścicielem daje `OrganizationProvisioner::forOwner()`
 * (tak robią `CompanyFactory` i `FisheryFactory`).
 *
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [];
    }
}
