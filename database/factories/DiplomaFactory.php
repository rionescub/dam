<?php

namespace Database\Factories;

use App\Models\Contest;
use App\Models\Diploma;
use App\Models\Score;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class DiplomaFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected $model = Diploma::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'contest_id' => Contest::factory(),
            'work_id' => Work::factory(),
            'score_id' => Score::factory(),
            'description' => $this->faker->paragraph(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
}
