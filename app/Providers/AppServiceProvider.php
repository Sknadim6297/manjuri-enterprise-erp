<?php

namespace App\Providers;

use App\Listeners\LogAuthenticationActivity;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            $destructive = [
                'migrate:fresh',
                'migrate:refresh',
                'migrate:reset',
                'db:wipe',
                'schema:drop',
            ];

            if (! in_array($event->command, $destructive, true)) {
                return;
            }

            $database = (string) config('database.connections.'.config('database.default').'.database');
            $input = $event->input;
            $forceWorking = $input && method_exists($input, 'getParameterOption')
                ? (bool) $input->getParameterOption('--force-working', false)
                : false;

            if ($database === 'manjuri_enterprise' && ! $forceWorking) {
                $event->output->writeln('<error>Blocked: destructive command against working DB manjuri_enterprise. Use manjuri_enterprise_testing only.</error>');
                exit(1);
            }
        });

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);
        
        // Share auth-related access data with all Inertia responses
        \Inertia\Inertia::share([
            'permissions' => function () {
                if (Auth::check()) {
                    return Auth::user()->permissions;
                }
                return [];
            },
            'allowedMenus' => function () {
                if (Auth::check()) {
                    /** @var \App\Models\User $user */
                    $user = Auth::user();

                    if ($user->is_super_admin) {
                        return \App\Models\Menu::active()
                            ->orderBy('sort_order')
                            ->pluck('name')
                            ->values();
                    }

                    return $user->menus()
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->pluck('name')
                        ->values();
                }

                return [];
            },
        ]);

        // Register authentication activity logging
        Event::subscribe(LogAuthenticationActivity::class);
    }
}
