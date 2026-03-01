<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use MuhammadKazimSadiq\FilamentVideoImporter\Jobs\ImportVideosJob;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\BunnyProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\VimeoProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\YouTubeProvider;
use Illuminate\Support\HtmlString;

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
            ->modalContent(view('filament-video-importer::preview-modal'))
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
            ->hidden(fn (Get $get) => 
                ! $get('platform') || 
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
                    ->label(fn (Get $get) => match($get('platform')) {
                        'youtube' => __('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.source_identifier.youtube'),
                        'vimeo' => __('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.source_identifier.vimeo'),
                        default => 'Source',
                    })
                    ->options(function (Get $get) {
                        $platform = $get('platform');
                        try {
                            if ($platform === 'youtube') {
                                if (! $get('fetch_from_channel')) return [];
                                $channel = $get('channel_identifier');
                                if (! $channel) return [];
                                return (new YouTubeProvider())->getPlaylists($channel);
                            }
                            if ($platform === 'vimeo') {
                                return (new VimeoProvider())->getFolders();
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
                                'youtube' => new YouTubeProvider(),
                                'vimeo' => new VimeoProvider(),
                                'bunny' => new BunnyProvider(),
                                default => null,
                            };

                            if (! $provider) return [];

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
                                if (! $search) return true;
                                return str_contains(strtolower($video['title']), strtolower($search)) || 
                                       str_contains(strtolower($video['id']), strtolower($search));
                            })
                            ->mapWithKeys(function ($video) {
                                $duration = $video['duration'] ? gmdate("H:i:s", (int) $video['duration']) : null;
                                $durationLabel = $duration ? "<span class='text-xs text-gray-400'>{$duration}</span>" : "";
                                
                                $previewIcon = '<button type="button" 
                                    x-on:click.stop.prevent="$dispatch(\'open-video-preview\', { url: \'' . ($video['embed_url'] ?? $video['url']) . '\', title: \'' . addslashes($video['title']) . '\' })"
                                    class="p-1.5 hover:bg-primary-50 rounded-full text-primary-600 transition-colors group/preview"
                                    title="' . __('filament-video-importer::video-importer.actions.import_videos.wizard.videos.fields.preview') . '">
                                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.644C3.301 7.823 6.96 5 11 5s7.699 2.823 8.964 7.036a1.012 1.012 0 0 1 0 .644C18.699 16.177 15.04 19 11 19s-7.699-2.823-8.964-7.036Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>
                                </button>';

                                $label = "<div class='flex items-center gap-3 p-2 transition-all duration-200 hover:bg-gray-50/50 rounded-lg group border border-transparent hover:border-gray-100 w-full'>
                                    <div class='relative shrink-0'>
                                        <img src='{$video['thumbnail']}' class='w-20 h-12 object-cover rounded shadow-sm' />
                                        <div class='absolute inset-0 bg-black/5 opacity-0 group-hover:opacity-100 transition-opacity rounded'></div>
                                    </div>
                                    <div class='flex flex-col min-w-0 flex-1'>
                                        <div class='flex items-center justify-between gap-4'>
                                            <span class='font-medium text-[13px] truncate leading-tight'>{$video['title']}</span>
                                            {$durationLabel}
                                        </div>
                                        <div class='flex items-center justify-between mt-1'>
                                            <span class='text-[10px] text-gray-400 truncate'>Id: {$video['id']}</span>
                                            {$previewIcon}
                                        </div>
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
                    ->default([
                        ['database_column' => 'title', 'api_field' => 'title'],
                        ['database_column' => 'description', 'api_field' => 'description'],
                        ['database_column' => 'external_id', 'api_field' => 'id'],
                        ['database_column' => 'url', 'api_field' => 'url'],
                        ['database_column' => 'thumbnail', 'api_field' => 'thumbnail'],
                        ['database_column' => 'duration', 'api_field' => 'duration'],
                    ]),
            ]);
    }

    protected function getDatabaseColumns(): array
    {
        $modelClass = config('video-importer.model');
        if (! class_exists($modelClass)) {
            return [];
        }

        $model = new $modelClass();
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
            foreach ($videosData as $video) {
                if (! in_array($video['id'], $selectedIds)) {
                    continue;
                }

                $importData = [
                    'platform' => $platform,
                ];

                foreach ($mapping as $map) {
                    $dbCol = $map['database_column'];
                    $apiField = $map['api_field'];
                    $importData[$dbCol] = $video[$apiField] ?? null;
                }

                $externalIdCol = collect($mapping)->firstWhere('api_field', 'id')['database_column'] ?? 'external_id';
                
                $query = $modelClass::where('platform', $platform);
                if (isset($importData[$externalIdCol])) {
                    $query->where($externalIdCol, $importData[$externalIdCol]);
                }

                if (! $query->exists()) {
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
