# Filament Video Importer

[![Latest Version on Packagist](https://img.shields.io/packagist/v/muhammadkazimsadiq/filament-video-importer.svg?style=flat-square)](https://packagist.org/packages/muhammadkazimsadiq/filament-video-importer)
[![Total Downloads](https://img.shields.io/packagist/dt/muhammadkazimsadiq/filament-video-importer.svg?style=flat-square)](https://packagist.org/packages/muhammadkazimsadiq/filament-video-importer)
[![License](https://img.shields.io/packagist/l/muhammadkazimsadiq/filament-video-importer.svg?style=flat-square)](https://packagist.org/packages/muhammadkazimsadiq/filament-video-importer)

The **Filament Video Importer** is a filament plugin that allows you to seamlessly import videos from **YouTube**, **Vimeo**, and **Bunny.net** directly into your Laravel database. 

It features a modern, user-friendly 4-step wizard with field mapping intelligence and field discovery.

---

## 🚀 Key Features

- **Multi-Platform**: Full support for YouTube, Vimeo, and Bunny.net (Stream).
- **Flexible Fetching**: Import entire playlists, folders, or specific video IDs.
- **Smart Mapping**: Automatically map API fields (Title, Duration, URL, etc.) to your custom database columns.
- **Background Imports**: Native support for **Laravel Queues** via a simple `->queue()` method.

---

## 📦 Installation

Install the package via composer:

```bash
composer require muhammadkazimsadiq/filament-video-importer
```

### 1. Migrations
Publish and run the migrations:

```bash
php artisan vendor:publish --tag="filament-video-importer-migrations"
php artisan migrate
```

### 2. Configuration
Publish the configuration file:

```bash
php artisan vendor:publish --tag="filament-video-importer-config"
```

---

## ⚙️ Configuration

### API Keys
Add your credentials to your `.env` file:

```env
YOUTUBE_API_KEY=your_youtube_key
VIMEO_ACCESS_TOKEN=your_vimeo_token
BUNNY_API_KEY=your_bunny_key
BUNNY_LIBRARY_ID=your_bunny_library_id
```

### Map Your Model
In `config/video-importer.php`, set the model where videos should be imported:

```php
'model' => \App\Models\Video::class,
```

---

## 🛠️ Usage

Register the `ImportVideosAction` in your Filament Resource's `headerActions()` or inside any Table/Page action list.

```php
use MuhammadKazimSadiq\FilamentVideoImporter\Actions\ImportVideosAction;

public static function table(Table $table): Table
{
    return $table
        ->headerActions([
            ImportVideosAction::make()
                ->label('Import Videos')
                ->queue(), // Enable background processing (Recommended for large playlists)
        ]);
}
```

---

## 🌍 Translations

The plugin supports multi-language setups. You can publish translations to customize them:

```bash
php artisan vendor:publish --tag="filament-video-importer-translations"
```

---

## 🧪 Testing

```bash
composer test
```

## 🤝 Credits

- [Muhammad Kazim](https://github.com/MuhammadKazimSadiq)
- [All Contributors](../../contributors)

## 📄 License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
