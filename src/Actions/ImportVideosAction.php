<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use MuhammadKazimSadiq\FilamentVideoImporter\Jobs\ImportVideosJob;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\BunnyProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\VimeoProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\YouTubeProvider;

class ImportVideosAction extends Action
{
    protected bool $shouldQueue = false;

    public function queue(bool $condition = true): static
    {
        $this->shouldQueue = $condition;

        return $this;
    }

    public static function getDefaultName(): ?string
    {
        return 'import_videos';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-video-importer::video-importer.actions.import_videos.label'))
            ->icon('heroicon-o-arrow-down-tray')
            ->modalWidth('4xl')
            ->modalHeading(__('filament-video-importer::video-importer.actions.import_videos.modal.heading'))
            ->modalDescription(__('filament-video-importer::video-importer.actions.import_videos.modal.description'))
            ->modalSubmitActionLabel(__('filament-video-importer::video-importer.actions.import_videos.modal.submit'))
            ->steps([
                $this->getPlatformStep(),
                $this->getSourceStep(),
                $this->getVideosStep(),
                $this->getMappingStep(),
            ])
            ->action(function (array $data) {
                $this->importVideos($data);
            });
    }

    protected function getPlatformStep(): Step
    {
        return Step::make('platform')
            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.platform.label'))
            ->schema([
                Select::make('platform')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.platform.fields.platform'))
                    ->options([
                        'youtube' => __('filament-video-importer::video-importer.platforms.youtube'),
                        'vimeo' => __('filament-video-importer::video-importer.platforms.vimeo'),
                        'bunny' => __('filament-video-importer::video-importer.platforms.bunny'),
                    ])
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (Set $set) {
                        $set('source_identifier', null);
                        $set('selected_videos', []);
                        $set('fetch_type', 'source');
                        // Clear caches
                        $sessionKeys = array_keys(session()->all());
                        foreach ($sessionKeys as $key) {
                            if (str_starts_with($key, 'fvi_cache_')) {
                                session()->forget($key);
                            }
                        }
                    }),

                Select::make('fetch_type')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.platform.fields.fetch_type'))
                    ->options([
                        'source' => __('filament-video-importer::video-importer.actions.import_videos.wizard.platform.fields.fetch_types.source'),
                        'video' => __('filament-video-importer::video-importer.actions.import_videos.wizard.platform.fields.fetch_types.video'),
                    ])
                    ->default('source')
                    ->required()
                    ->native(false)
                    ->live(),
            ]);
    }

    protected function getSourceStep(): Step
    {
        return Step::make('source')
            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.label'))
            ->hidden(
                fn (Get $get) => ! $get('platform') ||
                ($get('platform') === 'bunny' && $get('fetch_type') === 'source')
            )
            ->schema([
                Checkbox::make('fetch_from_channel')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.fetch_from_channel'))
                    ->visible(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source')
                    ->default(false)
                    ->live(),

                TextInput::make('channel_identifier')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.channel_identifier'))
                    ->visible(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source' && $get('fetch_from_channel'))
                    ->required(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source' && $get('fetch_from_channel'))
                    ->placeholder('e.g. @YouTubeHandle or UC...')
                    ->live(onBlur: true),

                TextInput::make('manual_playlist_id')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.playlist_id'))
                    ->visible(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source' && ! $get('fetch_from_channel'))
                    ->required(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source' && ! $get('fetch_from_channel'))
                    ->placeholder('Enter Playlist ID')
                    ->live(onBlur: true),

                Select::make('source_identifier')
                    ->label(fn (Get $get) => match ($get('platform')) {
                        'youtube' => __('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.source_identifier.youtube'),
                        'vimeo' => __('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.source_identifier.vimeo'),
                        default => 'Source',
                    })
                    ->options(function (Get $get) {
                        $platform = $get('platform');

                        try {
                            if ($platform === 'youtube') {
                                if (! $get('fetch_from_channel')) {
                                    return [];
                                }
                                $channel = $get('channel_identifier');
                                if (! $channel) {
                                    return [];
                                }

                                return (new YouTubeProvider)->getPlaylists($channel);
                            }
                            if ($platform === 'vimeo') {
                                return (new VimeoProvider)->getFolders();
                            }
                        } catch (\Exception $e) {
                            Notification::make()
                                ->title('Error fetching sources')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return [];
                        }

                        return [];
                    })
                    ->required(fn (Get $get) => ($get('fetch_type') === 'source' && $get('platform') === 'vimeo') || ($get('fetch_type') === 'source' && $get('platform') === 'youtube' && $get('fetch_from_channel')))
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->visible(fn (Get $get) => ($get('fetch_type') === 'source' && $get('platform') === 'vimeo') || ($get('fetch_type') === 'source' && $get('platform') === 'youtube' && $get('fetch_from_channel'))),

                TextInput::make('single_video_ids')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.single_video_ids'))
                    ->placeholder('Enter comma-separated IDs')
                    ->visible(fn (Get $get) => $get('fetch_type') === 'video')
                    ->required(fn (Get $get) => $get('fetch_type') === 'video')
                    ->live(onBlur: true),
            ]);
    }

    protected function getVideosStep(): Step
    {
        return Step::make('videos')
            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.videos.label'))
            ->schema([
                TextInput::make('video_search')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.videos.fields.search'))
                    ->placeholder(__('filament-video-importer::video-importer.actions.import_videos.wizard.videos.fields.search'))
                    ->prefixIcon('heroicon-m-magnifying-glass')
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get) => $set('selected_videos', $get('selected_videos'))), // Trigger refresh

                CheckboxList::make('selected_videos')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.videos.fields.videos'))
                    ->options(function (Get $get) {
                        $platform = $get('platform');
                        $fetchType = $get('fetch_type');
                        $singleIds = $get('single_video_ids');
                        $search = $get('video_search');

                        // Resolve the correct source ID based on the YouTube discovery logic or direct input
                        $source = $get('source_identifier');
                        if ($platform === 'youtube' && $fetchType === 'source' && ! $get('fetch_from_channel')) {
                            $source = $get('manual_playlist_id');
                        }

                        if ($platform !== 'bunny' && $fetchType === 'source' && ! $source) {
                            return [];
                        }

                        if ($fetchType === 'video' && ! $singleIds) {
                            return [];
                        }

                        // Performance: Cache the results in session to avoid redundant API calls on every checkbox toggle
                        $cacheKey = "fvi_cache_{$platform}_" . md5($source . $fetchType . $singleIds);
                        $videos = session()->get($cacheKey);

                        if (! $videos) {
                            $provider = match ($platform) {
                                'youtube' => new YouTubeProvider,
                                'vimeo' => new VimeoProvider,
                                'bunny' => new BunnyProvider,
                                default => null,
                            };

                            if (! $provider) {
                                return [];
                            }

                            try {
                                if ($fetchType === 'video') {
                                    $ids = explode(',', $singleIds);
                                    $videos = [];
                                    foreach ($ids as $id) {
                                        $videoData = $provider->getVideo(trim($id));
                                        if ($videoData) {
                                            $videos[] = $videoData;
                                        }
                                    }
                                } else {
                                    $videos = $provider->getVideos($source ?? '');
                                }
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Error fetching videos')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();

                                return [];
                            }

                            session()->put($cacheKey, $videos);
                            // Also keep the latest for mapping
                            session()->put('filament_video_importer_data', $videos);
                        }

                        return collect($videos)
                            ->filter(function ($video) use ($search) {
                                if (! $search) {
                                    return true;
                                }

                                return str_contains(strtolower($video['title']), strtolower($search)) ||
                                       str_contains(strtolower($video['id']), strtolower($search));
                            })
                            ->mapWithKeys(function ($video) {
                                $duration = $video['duration'] ? gmdate('H:i:s', (int) $video['duration']) : null;
                                $durationLabel = $duration ? "<span class='text-xs text-gray-400'>{$duration}</span>" : '';

                                $label = "<div class='flex items-center gap-3 p-1 w-full'>
                                    <img src='{$video['thumbnail']}' class='w-16 h-10 object-cover rounded shadow-sm shrink-0' />
                                    <div class='flex flex-col min-w-0 flex-1'>
                                        <div class='flex items-center justify-between gap-2'>
                                            <span class='font-medium text-[12px] truncate'>{$video['title']}</span>
                                            {$durationLabel}
                                        </div>
                                        <span class='text-[10px] text-gray-400 truncate'>Id: {$video['id']}</span>
                                    </div>
                                </div>";

                                return [$video['id'] => new HtmlString($label)];
                            })->toArray();
                    })
                    ->allowHtml()
                    ->required()
                    ->columns([
                        'default' => 1,
                        'lg' => 2,
                    ])
                    ->extraAttributes([
                        'class' => 'max-h-[50vh] overflow-y-auto px-2 py-1',
                    ])
                    ->gridDirection('vertical')
                    ->live(),
            ]);
    }

    protected function getMappingStep(): Step
    {
        return Step::make('mapping')
            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.label'))
            ->schema([
                Repeater::make('mapping')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.fields.mapping'))
                    ->table([
                        TableColumn::make(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.fields.database_column')),
                        TableColumn::make(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.fields.api_field')),
                    ])
                    ->schema([
                        Select::make('database_column')
                            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.fields.database_column'))
                            ->options($this->getDatabaseColumns())
                            ->required()
                            ->native(false),
                        Select::make('api_field')
                            ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.mapping.fields.api_field'))
                            ->options($this->getApiFields())
                            ->required()
                            ->native(false),
                    ])
                    ->columns(2)
                    ->extraAttributes([
                        'class' => 'max-h-[50vh] overflow-y-auto px-2 py-1',
                    ])
                    ->default(function () {
                        $configMapping = config('video-importer.mapping', []);

                        return collect($configMapping)
                            ->map(fn ($dbCol, $apiField) => [
                                'database_column' => $dbCol,
                                'api_field' => $apiField,
                            ])
                            ->values()
                            ->toArray();
                    }),
            ]);
    }

    protected function getDatabaseColumns(): array
    {
        $modelClass = config('video-importer.model');
        if (! class_exists($modelClass)) {
            return [];
        }

        $model = new $modelClass;
        $table = $model->getTable();

        $columns = Schema::getColumnListing($table);
        $exclude = ['id', 'created_at', 'updated_at', 'deleted_at'];

        return collect($columns)
            ->reject(fn ($column) => in_array($column, $exclude))
            ->mapWithKeys(fn ($column) => [$column => $column])
            ->toArray();
    }

    protected function getApiFields(): array
    {
        $videos = session()->get('filament_video_importer_data', []);
        if (empty($videos)) {
            return [
                'id' => 'id',
                'title' => 'title',
                'description' => 'description',
                'thumbnail' => 'thumbnail',
                'url' => 'url',
                'duration' => 'duration',
                'platform' => 'platform',
            ];
        }

        $firstVideo = $videos[0];

        return collect(array_keys($firstVideo))
            ->mapWithKeys(fn ($key) => [$key => $key])
            ->toArray();
    }

    protected function importVideos(array $data): void
    {
        $platform = $data['platform'];
        $selectedIds = $data['selected_videos'];
        $mapping = $data['mapping'] ?? [];
        $videosData = session()->get('filament_video_importer_data', []);

        $modelClass = config('video-importer.model');
        $importedCount = 0;

        if ($this->shouldQueue) {
            ImportVideosJob::dispatch(
                $platform,
                $selectedIds,
                $mapping,
                $videosData,
                $modelClass,
                auth()->id()
            );

            Notification::make()
                ->title('Import started in background')
                ->info()
                ->send();
        } else {
            $mappingConfig = config('video-importer.mapping', []);
            $platformCol = $mappingConfig['platform'] ?? null;
            $idField = $mappingConfig['id'] ?? 'id';

            $modelInstance = new $modelClass;
            $table = $modelInstance->getTable();
            $schema = $modelInstance->getConnection()->getSchemaBuilder();

            foreach ($videosData as $video) {
                if (! in_array($video['id'], $selectedIds)) {
                    continue;
                }

                $importData = [];

                foreach ($mapping as $map) {
                    $dbCol = $map['database_column'] ?? null;
                    $apiField = $map['api_field'] ?? null;

                    if (! is_string($dbCol) || empty($dbCol) || $dbCol === 'false' || ! is_string($apiField) || empty($apiField)) {
                        continue;
                    }

                    $importData[$dbCol] = $video[$apiField] ?? null;
                }

                // Platform helper: Strict validation
                $shouldAddPlatform = is_string($platformCol) &&
                                    ! empty($platformCol) &&
                                    $platformCol !== 'false' &&
                                    ! isset($importData[$platformCol]);

                if ($shouldAddPlatform && $schema->hasColumn($table, $platformCol)) {
                    $importData[$platformCol] = $platform;
                }

                // Detect ID column from active mapping
                $idMap = collect($mapping)->firstWhere('api_field', $idField);
                $externalIdCol = $idMap['database_column'] ?? null;

                $query = $modelClass::query();
                $hasUniqueFilters = false;

                // Apply platform filter with absolute certainty
                $canFilterPlatform = is_string($platformCol) &&
                                     ! empty($platformCol) &&
                                     $platformCol !== 'false' &&
                                     $schema->hasColumn($table, $platformCol);

                if ($canFilterPlatform) {
                    $query->where($platformCol, $platform);
                    $hasUniqueFilters = true;
                }

                // Apply ID filter with absolute certainty
                $canFilterId = is_string($externalIdCol) &&
                               ! empty($externalIdCol) &&
                               $externalIdCol !== 'false' &&
                               $schema->hasColumn($table, $externalIdCol) &&
                               isset($importData[$externalIdCol]);

                if ($canFilterId) {
                    $query->where($externalIdCol, $importData[$externalIdCol]);
                    $hasUniqueFilters = true;
                }

                if (! $hasUniqueFilters || ! $query->exists()) {
                    $modelClass::create($importData);
                    $importedCount++;
                }
            }

            Notification::make()
                ->title(__('filament-video-importer::video-importer.actions.import_videos.notifications.imported', ['count' => $importedCount]))
                ->success()
                ->send();
        }

        session()->forget('filament_video_importer_data');
    }
}
