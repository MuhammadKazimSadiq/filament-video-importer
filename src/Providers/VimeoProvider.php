<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Providers;

use Exception;
use Illuminate\Support\Facades\Http;

class VimeoProvider extends AbstractProvider
{
    public function getPlatform(): string
    {
        return 'vimeo';
    }

    public function getFolders(): array
    {
        $accessToken = $this->getConfig('access_token');
        if (! $accessToken) {
            throw new Exception('Vimeo access token is not configured.');
        }

        $response = Http::withToken($accessToken)
            ->get('https://api.vimeo.com/me/folders', [
                'per_page' => 100,
                'fields' => 'uri,name',
            ]);

        if ($response->failed()) {
            throw new Exception('Failed to fetch folders from Vimeo: ' . $response->body());
        }

        $data = $response->json();
        $folders = $data['data'] ?? [];

        $result = [];
        foreach ($folders as $folder) {
            $result[$folder['uri']] = $folder['name'];
        }

        return $result;
    }

    public function getVideos(string $sourceIdentifier): array
    {
        $accessToken = $this->getConfig('access_token');
        if (! $accessToken) {
            throw new Exception('Vimeo access token is not configured.');
        }

        // Folder ID is the last part of the URI, e.g., /me/folders/12345
        $folderId = basename($sourceIdentifier);

        $response = Http::withToken($accessToken)
            ->get("https://api.vimeo.com/me/projects/{$folderId}/videos", [
                'per_page' => 100,
                'fields' => 'uri,name,description,link,duration,pictures,width,height,player_embed_url,created_time,modified_time',
            ]);

        if ($response->failed()) {
            throw new Exception('Failed to fetch videos from Vimeo: ' . $response->body());
        }

        $data = $response->json();
        $videos = $data['data'] ?? [];

        return array_map(fn ($video) => $this->mapVideo($video), $videos);
    }

    public function getVideo(string $id): ?array
    {
        $accessToken = $this->getConfig('access_token');
        if (! $accessToken) {
            return null;
        }

        $response = Http::withToken($accessToken)
            ->get("https://api.vimeo.com/videos/{$id}", [
                'fields' => 'uri,name,description,link,duration,pictures,width,height,player_embed_url,created_time,modified_time',
            ]);

        if ($response->failed()) {
            return null;
        }

        return $this->mapVideo($response->json());
    }

    protected function mapVideo(array $video): array
    {
        $externalId = str_replace('/videos/', '', $video['uri']);

        $thumbnail = null;
        if (! empty($video['pictures']['sizes'])) {
            // Find a size closest to 640px width for optimal list performance
            $optimizedSize = collect($video['pictures']['sizes'])->first(fn ($size) => $size['width'] >= 640)
                ?? end($video['pictures']['sizes']);
            $thumbnail = $optimizedSize['link'] ?? null;
        }
        $thumbnail = $thumbnail ?? ($video['pictures']['base_link'] ?? null);

        return [
            'id' => $externalId,
            'title' => $video['name'] ?? '',
            'description' => $video['description'] ?? '',
            'thumbnail' => $thumbnail,
            'url' => $video['link'] ?? "https://vimeo.com/{$externalId}",
            'embed_url' => $video['player_embed_url'] ?? "https://player.vimeo.com/video/{$externalId}",
            'duration' => $video['duration'] ?? 0,
            'platform' => 'vimeo',
            'metadata' => $video,
        ];
    }
}
