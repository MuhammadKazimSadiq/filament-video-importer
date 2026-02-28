<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \MuhammadKazimSadiq\FilamentVideoImporter\FilamentVideoImporter
 */
class FilamentVideoImporter extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \MuhammadKazimSadiq\FilamentVideoImporter\FilamentVideoImporter::class;
    }
}
