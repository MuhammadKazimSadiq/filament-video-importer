<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Providers;

use MuhammadKazimSadiq\FilamentVideoImporter\Contracts\VideoProvider;

abstract class AbstractProvider implements VideoProvider
{
    protected function getConfig(string $key, mixed $default = null): mixed
    {
        return config("video-importer.{$this->getPlatform()}.{$key}", $default);
    }

    public function getFolders(): array
    {
        return [];
    }

    public function getPlaylists(string $channelIdentifier): array
    {
        return [];
    }
}
