# Setup

## Add API Keys

```env
# Youtube
YOUTUBE_API_KEY=your-youtube-api-key

# Vimeo
VIMEO_ACCESS_TOKEN=your-vimeo-access-token
VIMEO_CLIENT_ID=your-vimeo-client-id
VIMEO_CLIENT_SECRET=your-vimeo-client-secret

# Bunny
BUNNY_API_KEY=your-bunny-api-key
```    

## Add ENV to services.php

```php
<?php

return [
    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY'),
    ],
    'vimeo' => [
        'access_token' => env('VIMEO_ACCESS_TOKEN'),
        'client_id' => env('VIMEO_CLIENT_ID'),
        'client_secret' => env('VIMEO_CLIENT_SECRET'),
    ],
    'bunny' => [
        'api_key' => env('BUNNY_API_KEY'),
    ],
];
```

## Usage

Register the action in your Filament Resource or Page:

```php
use MuhammadKazimSadiq\FilamentVideoImporter\Actions\ImportVideosAction;

ImportVideosAction::make()
    ->queue() // Optional: Enable background processing
```

## Features

- **YouTube Integration**: Fetch from channel discover or direct playlist ID.
- **Queue Support**: Large imports can be offloaded to Laravel queues via `->queue()`.
- **Live Search**: Filter through large video lists instantly using the search box.
- **Premium Preview**: Watch videos in a sleek, glassmorphic modal before importing.
- **Smart Caching**: Session-based caching for API results to ensure a snappy UI.