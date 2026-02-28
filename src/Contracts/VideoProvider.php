<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Contracts;

interface VideoProvider
{
    /**
     * @return array<string, string> Name => URI/ID
     */
    public function getFolders(): array;

    /**
     * @param string $channelIdentifier
     * @return array<string, string> Title => ID
     */
    public function getPlaylists(string $channelIdentifier): array;

    /**
     * @param string $sourceIdentifier
     * @return array<int, array<string, mixed>> List of video data
     */
    public function getVideos(string $sourceIdentifier): array;

    /**
     * @param string $id
     * @return array<string, mixed>|null Video data
     */
    public function getVideo(string $id): ?array;

    /**
     * Get the platform identifier (e.g., 'youtube', 'vimeo', 'bunny')
     */
    public function getPlatform(): string;
}
