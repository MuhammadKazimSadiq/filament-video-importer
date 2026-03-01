<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Providers;

use Exception;
use Illuminate\Support\Facades\Http;

class YouTubeProvider extends AbstractProvider
{
    public function getPlatform(): string
    {
        return 'youtube';
    }

    public function getPlaylists(string $channelIdentifier): array
    {
        $apiKey = $this->getConfig('api_key');
        if (! $apiKey) {
            throw new Exception('YouTube API key is not configured.');
        }

        // 1. Get Channel ID (if handle is provided)
        $channelId = $this->getChannelId($channelIdentifier, $apiKey);

        // 2. Fetch Playlists
        $response = Http::get('https://www.googleapis.com/youtube/v3/playlists', [
            'part' => 'snippet',
            'channelId' => $channelId,
            'key' => $apiKey,
            'maxResults' => 50,
        ]);

        if ($response->failed()) {
            throw new Exception('Failed to fetch playlists from YouTube: ' . $response->body());
        }

        $data = $response->json();
        $playlists = $data['items'] ?? [];

        $result = [];
        foreach ($playlists as $playlist) {
            $result[$playlist['id']] = $playlist['snippet']['title'];
        }

        return $result;
    }

    public function getVideos(string $sourceIdentifier): array
    {
        return $this->getPlaylistItems($sourceIdentifier);
    }

    public function getVideo(string $id): ?array
    {
        $apiKey = $this->getConfig('api_key');
        if (! $apiKey) {
            return null;
        }

        $response = Http::get('https://www.googleapis.com/youtube/v3/videos', [
            'part' => 'snippet,contentDetails',
            'id' => $id,
            'key' => $apiKey,
        ]);

        if ($response->failed()) {
            return null;
        }

        $item = $response->json()['items'][0] ?? null;
        if (! $item) {
            return null;
        }

        $snippet = $item['snippet'];
        $contentDetails = $item['contentDetails'] ?? null;

        return [
            'id' => $id,
            'title' => $snippet['title'] ?? '',
            'description' => $snippet['description'] ?? '',
            'thumbnail' => $snippet['thumbnails']['medium']['url'] ?? ($snippet['thumbnails']['default']['url'] ?? ''),
            'url' => "https://www.youtube.com/watch?v={$id}",
            'embed_url' => "https://www.youtube.com/embed/{$id}",
            'duration' => $contentDetails ? $this->parseDuration($contentDetails['duration']) : 0,
            'platform' => 'youtube',
            'metadata' => $item,
        ];
    }

    protected function getPlaylistItems(string $sourceIdentifier): array
    {
        $apiKey = $this->getConfig('api_key');
        if (! $apiKey) {
            throw new Exception('YouTube API key is not configured.');
        }

        $allItems = [];
        $pageToken = null;

        do {
            $response = Http::get('https://www.googleapis.com/youtube/v3/playlistItems', [
                'part' => 'snippet,contentDetails',
                'playlistId' => trim($sourceIdentifier),
                'key' => $apiKey,
                'maxResults' => 50,
                'pageToken' => $pageToken,
            ]);

            if ($response->failed()) {
                throw new Exception('Failed to fetch videos from YouTube: ' . $response->body());
            }

            $data = $response->json();
            $items = $data['items'] ?? [];
            if (empty($items)) {
                break;
            }

            $videoIds = collect($items)->map(fn ($item) => $item['snippet']['resourceId']['videoId'] ?? '')->filter()->implode(',');

            // Batch fetch durations and optimized thumbnails
            $detailsResponse = Http::get('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'snippet,contentDetails',
                'id' => $videoIds,
                'key' => $apiKey,
            ]);

            $detailsData = $detailsResponse->successful() ? collect($detailsResponse->json()['items'] ?? [])->keyBy('id') : collect();

            foreach ($items as $item) {
                $snippet = $item['snippet'] ?? null;
                if (! $snippet) {
                    continue;
                }

                $videoId = $snippet['resourceId']['videoId'] ?? '';
                $videoDetails = $detailsData->get($videoId);
                $videoSnippet = $videoDetails['snippet'] ?? $snippet;

                $allItems[] = [
                    'id' => $videoId,
                    'title' => $videoSnippet['title'] ?? '',
                    'description' => $videoSnippet['description'] ?? '',
                    'thumbnail' => $videoSnippet['thumbnails']['medium']['url'] ?? ($videoSnippet['thumbnails']['default']['url'] ?? ''),
                    'url' => "https://www.youtube.com/watch?v={$videoId}",
                    'embed_url' => "https://www.youtube.com/embed/{$videoId}",
                    'duration' => isset($videoDetails['contentDetails']['duration']) ? $this->parseDuration($videoDetails['contentDetails']['duration']) : 0,
                    'platform' => 'youtube',
                    'metadata' => $videoDetails ?? $item,
                ];
            }

            $pageToken = $data['nextPageToken'] ?? null;
        } while ($pageToken);

        return $allItems;
    }

    protected function getChannelId(string $identifier, string $apiKey): string
    {
        // If it looks like a channel ID (starts with UC)
        if (str_starts_with($identifier, 'UC')) {
            return $identifier;
        }

        // Search for channel by handle/name
        $response = Http::get('https://www.googleapis.com/youtube/v3/search', [
            'part' => 'snippet',
            'type' => 'channel',
            'q' => $identifier,
            'key' => $apiKey,
            'maxResults' => 1,
        ]);

        if ($response->failed()) {
            throw new Exception('Failed to search for channel on YouTube: ' . $response->body());
        }

        $data = $response->json();
        $channelId = $data['items'][0]['snippet']['channelId'] ?? null;

        if (! $channelId) {
            throw new Exception('Channel not found on YouTube.');
        }

        return $channelId;
    }

    protected function parseDuration(string $duration): int
    {
        try {
            $interval = new \DateInterval($duration);

            return ($interval->h * 3600) + ($interval->i * 60) + $interval->s;
        } catch (\Exception $e) {
            return 0;
        }
    }
}
