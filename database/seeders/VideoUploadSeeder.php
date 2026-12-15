<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Database\Seeder;

class VideoUploadSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing')) {
            return;
        }

        $client = Client::factory()->create();
        $uploader = User::factory()->create();
        VideoUpload::factory()->count(12)->recycle([$client, $uploader])->state(fn (): array => [
            'uploaded_at' => now()->subHours(fake()->numberBetween(0, 168)),
        ])->create();
    }
}
