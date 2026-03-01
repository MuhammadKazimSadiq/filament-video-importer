<?php

// config for MuhammadKazimSadiq/FilamentVideoImporter
return [
    /*
    |--------------------------------------------------------------------------
    | Target Model
    |--------------------------------------------------------------------------
    |
    | The model that videos will be imported into.
    |
    */
    'model' => \App\Models\Video::class,

    /*
    |--------------------------------------------------------------------------
    | YouTube Configuration
    |--------------------------------------------------------------------------
    */
    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Vimeo Configuration
    |--------------------------------------------------------------------------
    */
    'vimeo' => [
        'access_token' => env('VIMEO_ACCESS_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Bunny.net Configuration
    |--------------------------------------------------------------------------
    */
    'bunny' => [
        'api_key' => env('BUNNY_API_KEY'),
        'library_id' => env('BUNNY_LIBRARY_ID'),
    ],
    /*
    |--------------------------------------------------------------------------
    | Default Field Mapping
    |--------------------------------------------------------------------------
    |
    | Define the default database columns for imported video fields.
    | Set a column to 'false' or leave it out if you don't want to import it.
    |
    */
    'mapping' => [
        'platform' => 'platform',
        'id' => 'external_id',
        'title' => 'title',
        'description' => 'description',
        'url' => 'url',
        'thumbnail' => 'thumbnail',
        'duration' => 'duration',
    ],
];
