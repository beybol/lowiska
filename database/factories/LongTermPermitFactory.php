<?php

namespace Database\Factories;

use App\Models\Fishery;
use App\Models\LongTermPermit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Domyślnie: pozwolenie zwykłe — organizacja nowego łowiska i to łowisko w zakresie.
 * `forFishery()` / `forFisheries()` — zakres z podanych łowisk (organizacja z pierwszego).
 *
 * @extends Factory<LongTermPermit>
 */
class LongTermPermitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(2, true),
            'is_active' => false,
            'description' => $this->faker->sentence(),
            'valid_from' => $this->faker->date(),
            'valid_to' => $this->faker->date(),
            'price' => $this->faker->randomFloat(2, 1, 1000),
            'sales_limit' => $this->faker->numberBetween(1, 100),
            'is_for_child' => false,
        ];
    }

    /**
     * Zakres przenosi do `afterCreating` relacja `fisheries` ustawiona na niezapisanym modelu.
     */
    public function configure(): static
    {
        return $this
            ->afterMaking(function (LongTermPermit $permit): void {
                if ($permit->getAttribute('organization_id') === null) {
                    $fishery = Fishery::factory()->create();
                    $permit->organization_id = $fishery->organization_id;
                    $permit->setRelation('fisheries', new Collection([$fishery]));
                }
            })
            ->afterCreating(function (LongTermPermit $permit): void {
                if ($permit->relationLoaded('fisheries')) {
                    $permit->fisheries()->syncWithoutDetaching($permit->fisheries->modelKeys());
                    $permit->unsetRelation('fisheries');
                }
            });
    }

    public function forFishery(Fishery $fishery): static
    {
        return $this->forFisheries([$fishery]);
    }

    /**
     * @param  list<Fishery>  $fisheries
     */
    public function forFisheries(array $fisheries): static
    {
        return $this
            ->state(['organization_id' => $fisheries[0]->organization_id])
            ->afterMaking(fn (LongTermPermit $permit) => $permit->setRelation('fisheries', new Collection($fisheries)));
    }
}
