<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentVideoImporterServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-video-importer';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile('video-importer')
            ->hasTranslations()
            ->hasViews();
    }
}
