<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Providers;

use Exception;
use Illuminate\Support\Facades\Http;

class BunnyProvider extends AbstractProvider
{
    public function getPlatform(): string
    {
        return 'bunny';
    }

    public function getVideos(string $sourceIdentifier = ''): array
    {
        $apiKey = $this->getConfig('api_key');
        $libraryId = $this->getConfig('library_id');

        if (! $apiKey || ! $libraryId) {
            throw new Exception('Bunny.net API key or library ID is not configured.');
        }

        $page = 1;
        $itemsPerPage = 100;
        $videos = [];

        do {
            $response = Http::withHeaders([
                'AccessKey' => $apiKey,
            ])->get("https://video.bunnycdn.com/library/{$libraryId}/videos", [
                'page' => $page,
                'itemsPerPage' => $itemsPerPage,
            ]);

            if ($response->failed()) {
                throw new Exception('Failed to fetch videos from Bunny.net: ' . $response->body());
            }

            $data = $response->json();
            $items = $data['items'] ?? [];
            $videos = array_merge($videos, $items);

            $page++;
        } while (! empty($items));

        return array_map(fn ($video) => $this->mapVideo($video, $libraryId), $videos);
    }

    public function getVideo(string $id): ?array
    {
        $apiKey = $this->getConfig('api_key');
        $libraryId = $this->getConfig('library_id');

        if (! $apiKey || ! $libraryId) {
            return null;
        }

        $response = Http::withHeaders([
            'AccessKey' => $apiKey,
        ])->get("https://video.bunnycdn.com/library/{$libraryId}/videos/{$id}");

        if ($response->failed()) {
            return null;
        }

        return $this->mapVideo($response->json(), $libraryId);
    }

    protected function mapVideo(array $video, string $libraryId): array
    {
        return [
            'id' => $video['guid'] ?? '',
            'title' => $video['title'] ?? '',
            'description' => $video['description'] ?? null,
            'thumbnail' => "https://vz-{$libraryId}.b-cdn.net/{$video['guid']}/thumbnail.jpg?width=640",
            'url' => "https://video.bunnycdn.com/video/{$video['guid']}",
            'embed_url' => "https://iframe.mediadelivery.net/embed/{$libraryId}/{$video['guid']}",
            'duration' => $video['length'] ?? 0,
            'platform' => 'bunny',
            'metadata' => $video,
        ];
    }
}
