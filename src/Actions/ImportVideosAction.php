<?php

namespace MuhammadKazimSadiq\FilamentVideoImporter\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schema;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\BunnyProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\VimeoProvider;
use MuhammadKazimSadiq\FilamentVideoImporter\Providers\YouTubeProvider;

class ImportVideosAction extends Action
{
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
                ($get('platform') === 'bunny' && $get('fetch_type') === 'source') ||
                ($get('fetch_type') === 'video')
            )
            ->schema([
                TextInput::make('channel_identifier')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.source.fields.channel_identifier'))
                    ->visible(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source')
                    ->required(fn (Get $get) => $get('platform') === 'youtube' && $get('fetch_type') === 'source')
                    ->placeholder('e.g. @YouTubeHandle or UC...')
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
                    ->required(fn (Get $get) => $get('fetch_type') === 'source')
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->visible(fn (Get $get) => $get('fetch_type') === 'source'),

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
                CheckboxList::make('selected_videos')
                    ->label(__('filament-video-importer::video-importer.actions.import_videos.wizard.videos.fields.videos'))
                    ->options(function (Get $get) {
                        $platform = $get('platform');
                        $source = $get('source_identifier');
                        $fetchType = $get('fetch_type');
                        $singleIds = $get('single_video_ids');

                        if ($platform !== 'bunny' && $fetchType === 'source' && ! $source) {
                            return [];
                        }

                        if ($fetchType === 'video' && ! $singleIds) {
                            return [];
                        }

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
                        
                        // Store full data in session for mapping step
                        session()->put('filament_video_importer_data', $videos);

                        return collect($videos)->mapWithKeys(function ($video) {
                            $duration = $video['duration'] ? gmdate("H:i:s", (int) $video['duration']) : null;
                            $durationLabel = $duration ? "<span class='text-xs text-gray-400'>{$duration}</span>" : "";
                            
                            $label = "<div class='flex items-center gap-4 p-2 transition-all duration-200 hover:bg-gray-50/50 rounded-lg group'>
                                <div class='relative shrink-0'>
                                    <img src='{$video['thumbnail']}' class='w-24 h-14 object-cover rounded-md shadow-sm border border-gray-100' />
                                    <div class='absolute inset-0 bg-black/5 opacity-0 group-hover:opacity-100 transition-opacity rounded-md'></div>
                                </div>
                                <div class='flex flex-col min-w-0'>
                                    <span class='font-medium text-sm truncate leading-tight'>{$video['title']}</span>
                                    {$durationLabel}
                                </div>
                            </div>";

                            return [$video['id'] => $label];
                        })->toArray();
                    })
                    ->allowHtml()
                    ->required()
                    ->columns(1)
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

        session()->forget('filament_video_importer_data');
    }
}
