<?php

namespace App\Providers;

use App\Models\Client;
use App\Models\User;
use App\Services\QStash\QStashExecutionHandler;
use App\Services\QStash\QStashOutboxDispatcher;
use App\Services\QStash\QStashPublicationHandler;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->runningUnitTests() || QStashOutboxDispatcher::enabled()) {
            $this->app->bind(QStashExecutionHandler::class, QStashPublicationHandler::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('share-client-schedule', fn (User $user): bool => $user->isAdmin());

        Gate::define('manage-workspace', fn (User $user): bool => $user->isAdmin()
            || (app()->isLocal() && config('app.dev_unrestricted_workspace') === true));

        Gate::define('view-client', fn (User $user, Client $client): Response => Client::query()
            ->visibleTo($user)->whereKey($client->id)->exists()
                ? Response::allow()
                : Response::denyAsNotFound());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::preventLazyLoading(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        URL::forceHttps(
            app()->isProduction(),
        );

        $appUrl = (string) config('app.url');
        $request = app()->runningInConsole() ? null : request();
        $viaTunnel = $request !== null && (
            $request->headers->has('cf-connecting-ip')
            || $request->header('x-forwarded-proto') === 'https'
            || $request->getHost() === parse_url($appUrl, PHP_URL_HOST)
        );
        if (app()->isLocal() && $viaTunnel && str_starts_with($appUrl, 'https://')) {
            URL::forceRootUrl($appUrl);
            URL::forceHttps(true);
        }

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
