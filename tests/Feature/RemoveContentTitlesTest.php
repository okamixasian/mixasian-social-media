<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveContentTitlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_preserves_scheduled_media_publications_and_upload_history(): void
    {
        $migration = require database_path('migrations/2026_12_29_004450_drop_content_titles_from_content_items_and_video_uploads.php');
        $migration->down();
        $client = Client::factory()->create();
        $item = $client->contentItems()->create([
            'format' => 'reels', 'platforms' => ['facebook'], 'caption' => "Launch\n🎥",
            'media' => [['path' => 'video.mp4', 'name' => 'video.mp4', 'mime' => 'video/mp4']],
            'proposed_at' => now()->addHour(),
        ]);
        $item->forceFill(['status' => 'scheduled'])->save();
        $target = $item->publications()->create([
            'platform' => 'facebook', 'account_id' => '120', 'status' => 'pending', 'available_at' => $item->proposed_at,
        ]);
        $upload = VideoUpload::factory()->recycle($client)->create(['client_content_item_id' => $item->id, 'format' => 'reels']);
        $history = VideoUpload::factory()->recycle($client)->create();
        $records = [$item, $target, $upload, $history];
        $snapshot = fn () => array_map(fn ($record) => $record->refresh()->getRawOriginal(), $records);
        $before = array_map(fn ($attributes) => Arr::except($attributes, 'title'), $snapshot());
        DB::table('client_content_items')->update(['title' => 'Old name']);
        DB::table('video_uploads')->update(['title' => 'Old copy']);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('client_content_items', 'title'));
        $this->assertFalse(Schema::hasColumn('video_uploads', 'title'));
        $this->assertSame($before, $snapshot());
        $this->assertSame($item->id, $upload->client_content_item_id);
        $this->assertNull($history->client_content_item_id);
    }
}
