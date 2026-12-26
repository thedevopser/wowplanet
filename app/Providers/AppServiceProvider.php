<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Import\ImportWaitReporter;
use App\Application\Player\CurrentPlayer;
use App\Application\Services\Todo\TodoListBuilder;
use App\Http\Localization\AppLocale;
use App\Http\Localization\LocalizedRouteTable;
use App\Http\Localization\LocalizedUrls;
use App\Jobs\DescribeQueuedJob;
use Carbon\FactoryImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Psr\Clock\ClockInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Le suivi d'un import interroge le serveur chaque seconde : une minute de suivi en
     * coûte soixante. Le plafond en laisse autant pour un second onglet et autant pour
     * naviguer, sans quoi suivre un import fermerait le panneau au bout de trente secondes.
     */
    private const int ADMIN_REQUESTS_PER_MINUTE = 180;

    /**
     * A sheet costs about twenty Blizzard calls when its cache is cold: twenty sheets a minute
     * leave a reader room to browse, and keep a crawler from draining the hourly quota.
     */
    public const int CHARACTER_PAGES_PER_MINUTE = 20;

    public function register(): void
    {
        $this->app->scoped(CurrentPlayer::class);

        // Le rapporteur d'attente porte le job suivi : sept importers et le client API
        // doivent voir le même, sans quoi chacun publierait dans le vide.
        $this->app->singleton(ImportWaitReporter::class);

        $this->app->singleton(
            LocalizedRouteTable::class,
            fn (): LocalizedRouteTable => LocalizedRouteTable::fromFile(resource_path('js/i18n/localizedRoutes.json')),
        );

        $this->app->singleton(function (): LocalizedUrls {
            /** @var string $appUrl */
            $appUrl = config('app.url', '');

            return new LocalizedUrls($this->app->make(LocalizedRouteTable::class), $appUrl);
        });

        // Carbon's default factory honours the test clock set by travelTo().
        $this->app->bind(ClockInterface::class, static fn (): ClockInterface => FactoryImmutable::getDefaultInstance());

        $this->app->bind(TodoListBuilder::class, static fn (): TodoListBuilder => new TodoListBuilder(AppLocale::current()));
    }

    public function boot(): void
    {
        /** @var string $appUrl */
        $appUrl = config('app.url', '');
        if (str_contains($appUrl, 'https://')) {
            URL::forceScheme('https');
        }

        Queue::createPayloadUsing(new DescribeQueuedJob);

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->ip()));

        RateLimiter::for('authenticated', fn (Request $request): Limit => Limit::perMinute(30)->by($request->session()->getId()));

        RateLimiter::for('character-page', fn (Request $request): Limit => Limit::perMinute(self::CHARACTER_PAGES_PER_MINUTE)->by((string) $request->ip()));

        RateLimiter::for('admin', fn (Request $request): Limit => Limit::perMinute(self::ADMIN_REQUESTS_PER_MINUTE)->by($request->session()->getId()));
    }
}
