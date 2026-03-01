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

        foreach ($this->videosData as $video) {
            if (! in_array($video['id'], $this->selectedIds)) {
                continue;
            }

            $importData = [
                'platform' => $this->platform,
            ];

            foreach ($this->mapping as $map) {
                $dbCol = $map['database_column'];
                $apiField = $map['api_field'];
                $importData[$dbCol] = $video[$apiField] ?? null;
            }

            $externalIdCol = collect($this->mapping)->firstWhere('api_field', 'id')['database_column'] ?? 'external_id';
            
            $query = ($this->modelClass)::where('platform', $this->platform);
            if (isset($importData[$externalIdCol])) {
                $query->where($externalIdCol, $importData[$externalIdCol]);
            }

            if (! $query->exists()) {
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
