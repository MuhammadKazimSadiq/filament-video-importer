<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Filament\Notifications\Notification;

class ImportVideosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        protected string $platform,
        protected array $selectedIds,
        protected array $mapping,
        protected array $videosData,
        protected string $modelClass,
        protected ?int $userId = null
    ) {}

    public function handle(): void
    {
        $importedCount = 0;

        $mappingConfig = config('video-importer.mapping', []);
        $platformCol = $mappingConfig['platform'] ?? null;
        $idField = $mappingConfig['id'] ?? 'id';
        
        $modelInstance = new ($this->modelClass);
        $table = $modelInstance->getTable();
        $connection = $modelInstance->getConnectionName();
        $schema = \Illuminate\Support\Facades\Schema::connection($connection);

        foreach ($this->videosData as $video) {
            if (! in_array($video['id'], $this->selectedIds)) {
                continue;
            }

            $importData = [];

            foreach ($this->mapping as $map) {
                $dbCol = $map['database_column'] ?? null;
                $apiField = $map['api_field'] ?? null;

                if (! is_string($dbCol) || empty($dbCol) || ! is_string($apiField) || empty($apiField)) {
                    continue;
                }

                $importData[$dbCol] = $video[$apiField] ?? null;
            }

            // Platform helper: Only add if it's a valid string and exists in the table structure
            if (is_string($platformCol) && ! empty($platformCol) && ! isset($importData[$platformCol])) {
                if ($schema->hasColumn($table, $platformCol)) {
                    $importData[$platformCol] = $this->platform;
                }
            }

            // Detect ID column from active mapping
            $idMap = collect($this->mapping)->firstWhere('api_field', $idField);
            $externalIdCol = $idMap['database_column'] ?? null;
            
            $query = ($this->modelClass)::query();
            $hasUniqueFilters = false;
            
            // Apply platform filter only if column exists
            if (is_string($platformCol) && ! empty($platformCol) && $schema->hasColumn($table, $platformCol)) {
                $query->where($platformCol, $this->platform);
                $hasUniqueFilters = true;
            }

            // Apply ID filter only if column exists and we have data for it
            if (is_string($externalIdCol) && ! empty($externalIdCol) && $schema->hasColumn($table, $externalIdCol) && isset($importData[$externalIdCol])) {
                $query->where($externalIdCol, $importData[$externalIdCol]);
                $hasUniqueFilters = true;
            }

            // Check existence based on constructed query
            if (! $hasUniqueFilters || ! $query->exists()) {
                ($this->modelClass)::create($importData);
                $importedCount++;
            }
        }

        if ($this->userId) {
            $user = config('auth.providers.users.model')::find($this->userId);
            if ($user) {
                Notification::make()
                    ->title(__('filament-video-importer::video-importer.actions.import_videos.notifications.imported', ['count' => $importedCount]))
                    ->success()
                    ->sendToDatabase($user);
            }
        }
    }
}
