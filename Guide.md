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