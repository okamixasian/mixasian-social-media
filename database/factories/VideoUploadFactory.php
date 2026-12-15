<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VideoUpload> */
class VideoUploadFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'user_id' => User::factory(),
            'uploader_name' => fn (array $attributes): string => User::query()->whereKey($attributes['user_id'])->firstOrFail()->name,
            'title' => fake()->sentence(4),
            'format' => fake()->randomElement(['reels', 'story']),
            'uploaded_at' => now()->utc(),
        ];
    }
}
