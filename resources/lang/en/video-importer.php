<?php

return [
    'actions' => [
        'import_videos' => [
            'label' => 'Import Videos',
            'modal' => [
                'heading' => 'Import Videos',
                'description' => 'Select a platform and fetch videos to import into your database.',
                'submit' => 'Import Selected',
            ],
            'wizard' => [
                'platform' => [
                    'label' => 'Select Platform',
                    'fields' => [
                        'platform' => 'Platform',
                        'fetch_type' => 'Fetch Type',
                        'fetch_types' => [
                            'source' => 'Fetch from Folder/Playlist',
                            'video' => 'Individual Video ID(s)',
                        ],
                    ],
                ],
                'source' => [
                    'label' => 'Select Source',
                    'fields' => [
                        'fetch_from_channel' => 'Fetch playlists from channel',
                        'channel_identifier' => 'Channel Handle or ID',
                        'playlist_id' => 'Playlist ID',
                        'source_identifier' => [
                            'youtube' => 'Select Playlist',
                            'vimeo' => 'Select Folder',
                        ],
                        'single_video_ids' => 'Video IDs (comma-separated)',
                    ],
                ],
                'videos' => [
                    'label' => 'Select Videos',
                    'fields' => [
                        'search' => 'Search videos...',
                        'preview' => 'Preview',
                        'videos' => 'Videos to Import',
                    ],
                ],
                'mapping' => [
                    'label' => 'Map Fields',
                    'fields' => [
                        'mapping' => 'Database Mapping',
                        'database_column' => 'Database Column',
                        'api_field' => 'API Field',
                    ],
                ],
            ],
            'notifications' => [
                'imported' => 'Imported :count videos successfully.',
            ],
        ],
    ],
    'platforms' => [
        'youtube' => 'YouTube',
        'vimeo' => 'Vimeo',
        'bunny' => 'Bunny.net',
    ],
];
