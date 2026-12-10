<?php

namespace Code16\OzuClient;

use Closure;
use Code16\OzuClient\OzuCms\OzuCollectionConfig;
use Code16\OzuClient\Support\Pagination\StaticLengthAwarePaginator;
use Code16\OzuClient\Support\Pagination\StaticPaginator;
use Code16\OzuClient\Support\Thumbnails\ImageKitThumbnail;
use Code16\OzuClient\Support\Thumbnails\KeyCdnThumbnail;
use Code16\OzuClient\Support\Thumbnails\LocalThumbnail;
use Code16\OzuClient\Support\Thumbnails\Thumbnail;
use Code16\OzuClient\View\Components\Content;
use Code16\OzuClient\View\Components\Embeds\File;
use Code16\OzuClient\View\Components\Embeds\Image;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class OzuServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('ozu-client')
            ->hasMigrations(['create_ozu_tables'])->runsMigrations()
            ->hasCommands([
                Console\ConfigureCmsCommand::class,
                Console\McpCommand::class,
                Console\FetchDataFromOzu::class,
                Console\DeployCommand::class,
            ])
            ->hasConfigFile();
    }

    public function register()
    {
        parent::register();

        $this->app->singleton(Client::class, function () {
            return new Client(
                apiHost: config('ozu-client.api_host'),
                apiKey: config('ozu-client.api_key'),
                apiVersion: config('ozu-client.api_version'),
            );
        });

        $this->app->bind(Paginator::class, StaticPaginator::class);
        $this->app->bind(LengthAwarePaginator::class, StaticLengthAwarePaginator::class);
        $this->app->bind(Thumbnail::class, function ($app) {
            if (!config('ozu-client.cdn_url')) {
                // if no CDN URL is set, use the local storage
                return $app->make(LocalThumbnail::class);
            }

            if (str(config('ozu-client.cdn_url'))->contains('kxcdn.com')) {
                return $app->make(KeyCdnThumbnail::class);
            }

            // ImageKit CDN also serves as a fallback
            return $app->make(ImageKitThumbnail::class);
        });
    }

    public function boot()
    {
        parent::boot();

        if (method_exists(PendingRequest::class, 'dontTruncateExceptions')) {
            Http::dontTruncateExceptions();
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ozu');

        $this->publishes([
            __DIR__.'/../resources/views/components/embeds' => resource_path('views/vendor/ozu/components/embeds'),
        ], 'ozu-views');

        Blade::componentNamespace('Code16\\OzuClient\\View\\Components\\Content', 'ozu-content');
        Blade::component(Content::class, 'ozu-content');
        Blade::component(Image::class, 'ozu-content-image');
        Blade::component(File::class, 'ozu-content-file');
        Blade::anonymousComponentPath(resource_path('views/vendor/ozu/components/embeds'));
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components/embeds');

        Paginator::currentPageResolver(function () {
            return request()->route()->parameter('page');
        });

        // Use Ozu's collectionKey as the morphMap key
        Relation::enforceMorphMap(
            collect(config('ozu-client.collections'))
                ->map(fn ($collection) => match (true) {
                    is_string($collection) => app($collection),
                    $collection instanceof Closure => $collection(),
                    default => $collection
                })
                ->map(function ($model) {
                    $sub = collect(
                        $model::configureOzuCollection(new OzuCollectionConfig())
                            ->subCollections()
                    )->map(fn ($subModel) => match (true) {
                        is_string($subModel) => app($subModel),
                        $subModel instanceof Closure => $subModel(),
                        default => $subModel
                    });

                    return collect([$model])->merge($sub);
                })
                ->flatten()
                ->mapWithKeys(fn ($class) => [$class->ozuCollectionKey() => $class::class])
                ->toArray()
        );
    }
}
