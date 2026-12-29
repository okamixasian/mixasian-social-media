<?php

namespace App\Services;

use App\Models\ClientContentItem;
use App\Models\ClientContentPublication;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MetaContentPublisher
{
    public function __construct(
        private MetaGraph $graph,
        private MusicVideoRenderer $music,
        private ClientContentFiles $files,
    ) {}

    public function mediaBaseUrl(): ?string
    {
        $configured = $this->files->isRemote()
            ? $this->files->baseUrl()
            : config('app.url');
        $url = rtrim((string) $configured, '/');
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        if (filter_var($url, FILTER_VALIDATE_URL) === false || ($parts['scheme'] ?? null) !== 'https'
            || $host === 'localhost' || str_ends_with($host, '.localhost')
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $ip = trim($host, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }

        return $url;
    }

    /** @return non-empty-list<string> */
    public function prepare(ClientContentPublication $target, ClientContentItem $item, string $token, int $timeout = 35): array
    {
        $files = $item->mediaForPublication();
        if ($files === []) {
            throw new MetaPublicationException('This content has no media to publish.');
        }

        $this->music->render($item);

        if ($target->platform === 'instagram') {
            return [$this->instagramContainer($target->account_id, $item, $token, $timeout)];
        }

        if ($files[0]['mime'] === 'video/mp4') {
            $endpoint = $this->facebookVideoEndpoint($target, $item);
            $videoId = $this->id($this->send('POST', $endpoint, $token, ['upload_phase' => 'start']), 'video_id');
            $this->uploadFacebookVideo($videoId, $files[0]['path'], $token);

            return [$videoId];
        }

        return array_map(function (array $file) use ($target, $token): string {
            if ($this->files->isRemote()) {
                $url = $this->remoteFileUrl($file['path']);

                return $this->id($this->send(
                    'POST', $target->account_id.'/photos', $token, ['published' => 'false', 'url' => $url],
                ));
            }

            $stream = $this->openMedia($file['path']);
            try {
                return $this->id($this->send(
                    'POST', $target->account_id.'/photos', $token, ['published' => 'false'],
                    upload: [$stream, basename($file['path']), $file['mime']],
                ));
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, $files);
    }

    public function ready(ClientContentPublication $target, string $token): bool
    {
        if ($target->platform === 'facebook') {
            return true;
        }

        return match ($this->instagramStatus($target, $token)) {
            'FINISHED' => true,
            'IN_PROGRESS' => false,
            'PUBLISHED' => throw new MetaPublicationException('This Instagram container is already published. Check Instagram for the post.', uncertain: true),
            'ERROR', 'EXPIRED' => throw new MetaPublicationException('Instagram could not process the media. Check its format and the media URL.'),
            default => throw new MetaPublicationException('Instagram did not return a processing status.', retryable: true),
        };
    }

    public function instagramStatus(ClientContentPublication $target, string $token): ?string
    {
        $containerId = $target->remote_ids[0] ?? null;
        if (! is_string($containerId) || ! ctype_digit($containerId)) {
            return null;
        }
        $data = $this->send('GET', $containerId, $token, ['fields' => 'status_code']);
        $status = $data['status_code'] ?? null;

        return is_string($status) ? $status : null;
    }

    public function publish(ClientContentPublication $target, ClientContentItem $item, string $token): string
    {
        $uploads = $target->remote_ids;
        if ($uploads === null || $uploads === [] || ! array_is_list($uploads)) {
            throw new MetaPublicationException('Meta did not return an upload ID.');
        }

        $expected = $target->platform === 'facebook' && $item->format === 'feed' ? count($item->media) : 1;
        if (count($uploads) !== $expected) {
            throw new MetaPublicationException('Meta did not return an upload ID.');
        }

        $ids = [];
        foreach ($uploads as $id) {
            if (! is_string($id) || $id === '') {
                throw new MetaPublicationException('Meta did not return an upload ID.');
            }
            $ids[] = $id;
        }

        if ($target->platform === 'instagram') {
            $result = $this->send('POST', $target->account_id.'/media_publish', $token, ['creation_id' => $ids[0]]);

            return $this->id($result, uncertain: true);
        }

        if ($item->format === 'feed') {
            $result = $this->send('POST', $target->account_id.'/feed', $token, [
                'message' => $item->caption ?? '',
                'attached_media' => json_encode(array_map(fn (string $id): array => ['media_fbid' => $id], $ids), JSON_THROW_ON_ERROR),
            ]);

            return $this->id($result, uncertain: true);
        }

        if ($item->mediaForPublication()[0]['mime'] !== 'video/mp4') {
            $result = $this->send('POST', $target->account_id.'/photo_stories', $token, ['photo_id' => $ids[0]]);

            return $this->id($result, 'post_id', uncertain: true);
        }

        $fields = ['video_id' => $ids[0], 'upload_phase' => 'finish'];
        if ($item->format === 'reels') {
            $fields += ['video_state' => 'PUBLISHED', 'description' => $item->caption ?? '', 'title' => $item->title];
        }

        $result = $this->send('POST', $this->facebookVideoEndpoint($target, $item), $token, $fields);

        if ($item->format === 'story') {
            return $this->id($result, 'post_id', uncertain: true);
        }

        if (($result['success'] ?? null) !== true) {
            throw new MetaPublicationException('Facebook did not confirm the Reel publication.', uncertain: true);
        }

        return $ids[0];
    }

    public function createCarouselChild(ClientContentPublication $target, ClientContentItem $item, string $token, int $index, int $timeout): string
    {
        return $this->id($this->send('POST', $target->account_id.'/media', $token, [
            'image_url' => $this->mediaUrl($item, (string) $index),
            'is_carousel_item' => 'true',
        ], timeout: $timeout));
    }

    /** @param list<string> $children */
    public function createCarouselParent(ClientContentPublication $target, ClientContentItem $item, string $token, array $children, int $timeout): string
    {
        return $this->id($this->send('POST', $target->account_id.'/media', $token, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => $item->caption ?? '',
        ], timeout: $timeout));
    }

    public function carouselStatus(string $id, string $token, string $subject): string
    {
        $data = $this->send('GET', $id, $token, ['fields' => 'status_code,status'], timeout: InstagramCarousel::STATUS_TIMEOUT);
        $status = $data['status_code'] ?? null;
        if ($status === 'ERROR') {
            throw new MetaPublicationException('Instagram could not process '.$subject.'. Check the image format and media URL.', diagnostics: [
                'container_status' => 'ERROR',
                'graph_subcode' => is_numeric($data['status'] ?? null) ? (int) $data['status'] : null,
            ]);
        }

        return is_string($status) ? $status : '';
    }

    private function instagramContainer(string $profile, ClientContentItem $item, string $token, int $timeout): string
    {
        $endpoint = $profile.'/media';
        $caption = $item->caption ?? '';

        if (count($item->media) > 1) {
            throw new MetaPublicationException('Instagram carousels require staged preparation.');
        }

        $isVideo = $item->mediaForPublication()[0]['mime'] === 'video/mp4';
        $fields = [($isVideo ? 'video_url' : 'image_url') => $this->mediaUrl($item, '0')];
        if ($item->format === 'story') {
            $fields['media_type'] = 'STORIES';
        } else {
            $fields['caption'] = $caption;
        }

        if ($item->format === 'reels') {
            $fields['media_type'] = 'REELS';
            if ($item->cover !== null) {
                $fields['cover_url'] = $this->mediaUrl($item, 'cover');
            }
        }

        // Instagram may fetch the file before responding. Leave time in the
        // 80-second job for rendering, checking status and publishing.
        return $this->id($this->send('POST', $endpoint, $token, $fields, timeout: $timeout));
    }

    private function mediaUrl(ClientContentItem $item, string $asset): string
    {
        $base = $this->mediaBaseUrl();
        if ($base === null) {
            throw new MetaPublicationException('Configure a public HTTPS media URL for Instagram publishing.');
        }

        if ($this->files->isRemote()) {
            $file = $asset === 'cover' ? $item->cover : ($item->mediaForPublication()[(int) $asset] ?? null);
            if ($file === null) {
                throw new MetaPublicationException('A scheduled media file is missing.');
            }

            return $this->remoteFileUrl($file['path'], $base);
        }

        $path = URL::temporarySignedRoute('content.publication-media', now()->addMinutes(30), [
            'contentItem' => $item->id, 'asset' => $asset,
        ], absolute: false);

        return $base.$path;
    }

    private function remoteFileUrl(string $path, ?string $base = null): string
    {
        $base ??= $this->mediaBaseUrl();
        if ($base === null) {
            throw new MetaPublicationException('Configure a public HTTPS media URL for remote media publishing.');
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return $base.'/'.$encodedPath;
    }

    private function facebookVideoEndpoint(ClientContentPublication $target, ClientContentItem $item): string
    {
        return $target->account_id.($item->format === 'story' ? '/video_stories' : '/video_reels');
    }

    private function uploadFacebookVideo(string $videoId, string $path, string $token): void
    {
        if ($this->files->isRemote()) {
            try {
                $response = Http::acceptJson()->connectTimeout(3)->timeout(45)->withoutRedirecting()
                    ->withHeaders([
                        'Authorization' => 'OAuth '.$token,
                        'file_url' => $this->remoteFileUrl($path),
                    ])
                    ->post('https://rupload.facebook.com/video-upload/'.$videoId);
            } catch (ConnectionException) {
                throw new MetaPublicationException('Meta video upload is temporarily unavailable.', retryable: true);
            }

            if (! $response->successful() || $response->json('success') !== true) {
                throw new MetaPublicationException('Facebook rejected the video upload. Check its format and public media URL.', retryable: $response->serverError());
            }

            return;
        }

        $stream = $this->openMedia($path);
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(45)->withoutRedirecting()
                ->withHeaders([
                    'Authorization' => 'OAuth '.$token,
                    'offset' => '0',
                    'file_size' => (string) $this->files->disk()->size($path),
                ])
                ->withBody(Utils::streamFor($stream), 'application/octet-stream')
                ->post('https://rupload.facebook.com/video-upload/'.$videoId);
        } catch (ConnectionException) {
            throw new MetaPublicationException('Meta video upload is temporarily unavailable.', retryable: true);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $response->successful() || $response->json('success') !== true) {
            throw new MetaPublicationException('Facebook rejected the video upload. Check its format.', retryable: $response->serverError());
        }
    }

    /** @return resource */
    private function openMedia(string $path)
    {
        $stream = $this->files->disk()->readStream($path);
        if (! is_resource($stream)) {
            throw new MetaPublicationException('A scheduled media file is missing.');
        }

        return $stream;
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array{resource, string, string}|null  $upload
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, string $token, array $fields, ?array $upload = null, int $timeout = 7): array
    {
        $request = $this->graph->authenticatedRequest($token, timeout: $timeout);
        if ($upload !== null) {
            [$stream, $name, $mime] = $upload;
            $request->attach('source', $stream, $name, ['Content-Type' => $mime]);
        }

        try {
            $response = $method === 'GET' ? $request->get($path, $fields) : $request->post($path, $fields);
        } catch (ConnectionException) {
            throw new MetaPublicationException('Meta did not respond. Check the connection.', retryable: true, uncertain: true, diagnostics: ['transport' => 'connection']);
        }

        $data = $response->json();
        if ($response->successful() && is_array($data) && ! isset($data['error'])) {
            return $data;
        }

        $code = (int) data_get($data, 'error.code', 0);
        $subcode = (int) data_get($data, 'error.error_subcode', 0);
        $rateLimit = $response->status() === 429 || in_array($code, [4, 17, 32, 613], true);
        $errorType = data_get($data, 'error.type');
        $message = $this->errorMessage($response->serverError(), $code, $subcode, $rateLimit, $data);

        throw new MetaPublicationException(
            $message,
            retryable: $response->status() === 408 || $rateLimit || $response->serverError() || data_get($data, 'error.is_transient') === true,
            uncertain: $response->status() === 408 || $response->serverError() || $response->successful() && ! isset($data['error']),
            diagnostics: [
                'http_status' => $response->status(),
                'graph_code' => $code,
                'graph_type' => in_array($errorType, ['OAuthException', 'GraphMethodException', 'FacebookApiException'], true) ? $errorType : null,
                'graph_subcode' => $subcode,
                'transient' => data_get($data, 'error.is_transient') === true,
                'rate_limited' => $rateLimit,
            ],
        );
    }

    private function errorMessage(bool $serverError, int $code, int $subcode, bool $rateLimit, mixed $data): string
    {
        if ($serverError) {
            return 'Meta is temporarily unavailable.';
        }
        if ($code === 190) {
            return 'The Meta token is invalid or expired. Reconnect the account.';
        }
        if ($rateLimit) {
            return 'Meta reached its publishing limit. Try again later.';
        }
        if (in_array($code, [10, 200], true)) {
            return 'Meta denied publishing permission for this account.';
        }

        $known = match ($subcode) {
            2207009 => 'Meta rejected the image aspect ratio. Instagram Feed supports 4:5 to 1.91:1.',
            2207003 => 'Meta timed out while downloading the media. Check the public media URL.',
            2207006 => 'Meta could not access the media URL. Ensure it is publicly reachable over HTTPS.',
            2207026 => 'Meta rejected the media format. Use JPEG for Instagram photos and MP4 for videos.',
            2207052 => 'Meta could not fetch the media from the URL. Ensure it returns the file directly.',
            default => null,
        };
        if ($known !== null) {
            return $known;
        }

        $detail = data_get($data, 'error.error_user_msg') ?: data_get($data, 'error.message');
        if (! is_string($detail) || trim($detail) === '') {
            return 'Meta rejected the request. Check the media and account configuration.';
        }

        $clean = preg_replace('/access_token=[^&\s]+/i', 'access_token=[redacted]', trim($detail)) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $suffix = $code > 0
            ? ($subcode > 0 ? " (code {$code}/{$subcode})" : " (code {$code})")
            : '';

        return Str::limit($clean, 240 - strlen($suffix), '…').$suffix;
    }

    /** @param array<string, mixed> $result */
    private function id(array $result, string $field = 'id', bool $uncertain = false): string
    {
        $id = $result[$field] ?? null;
        if ((! is_int($id) && ! is_string($id)) || preg_match('/^\d+(?:_\d+)?$/D', (string) $id) !== 1) {
            throw new MetaPublicationException('Meta returned no valid publication ID.', uncertain: $uncertain);
        }

        return (string) $id;
    }
}
