<?php

namespace App\Support\Media;

use App\Support\Media\Console\IndexMediaCommand;
use App\Support\Media\Console\RecoverMediaCommand;
use App\Support\Media\Contracts\BrandNames;
use App\Support\Media\Contracts\MediaSizes;
use App\Support\Media\Import\PinnedFetcher;
use App\Support\Media\Import\UrlImporter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The media library's bindings, commands, rate limiters and routes. The app's own provider
 * registers what is particular to it: the places that store library paths (MediaReferences),
 * the Gate abilities media.view, media.upload, media.edit and media.delete, and, when it wants
 * them, its own MediaSizes and BrandNames.
 */
class MediaLibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // An app may bind its own sizes or brand names, read from its settings, before this runs.
        $this->app->bindIf(MediaSizes::class, ConfigMediaSizes::class);
        $this->app->bindIf(BrandNames::class, NamePropertyBrands::class);
        // Scoped so the count of copies made resets with each request or job.
        $this->app->scoped(MediaCache::class);
        // Scoped so whether the media table exists is asked once per request or job.
        $this->app->scoped(MediaLibrary::class);
        // One registry for the whole app: an app registers its own sources on it.
        $this->app->singleton(MediaReferences::class);
        $this->app->singleton(PinnedFetcher::class);
        $this->app->singleton(UrlImporter::class);
    }

    public function boot(): void
    {
        MediaPath::assertConfig();

        if ($this->app->runningInConsole()) {
            $this->commands([IndexMediaCommand::class, RecoverMediaCommand::class]);
        }

        $this->defineLimiters();

        // After every provider has booted, so an app that settles its admin prefix while
        // booting (from its settings, say) can set routes.prefix first.
        $this->app->booted(function (): void {
            if (config('media.routes.enabled')) {
                $this->loadRoutesFrom(__DIR__.'/Http/routes.php');
            }
        });
    }

    /**
     * Counted per signed-in admin, or per address for a request without one. Reads are generous
     * because a picker browses as the admin types; writes are fewer; an import makes this
     * server download someone else's file, so it has a tighter limit on top of the write limit.
     */
    protected function defineLimiters(): void
    {
        foreach (['media-reads' => 240, 'media-writes' => 60, 'media-imports' => 10] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by($name.':'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Too many library requests in a short time. Wait a minute, then try again.',
                ], 429, $headers)));
        }
    }
}
