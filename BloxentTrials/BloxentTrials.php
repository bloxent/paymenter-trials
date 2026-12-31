<?php

namespace Paymenter\Extensions\Others\BloxentTrials;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Invoice\Paid;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentTrials\Livewire\Index;
use Paymenter\Extensions\Others\BloxentTrials\Livewire\Mine;
use Paymenter\Extensions\Others\BloxentTrials\Livewire\Start;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;
use Paymenter\Extensions\Others\BloxentTrials\Models\Take;

#[ExtensionMeta(
    name: 'Trials',
    description: 'Let people try a server before they pay, or give away small ones that are renewed by hand.',
    version: '1.0.1',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-trials',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSI1MyIgeT0iNiIgd2lkdGg9IjIyIiBoZWlnaHQ9IjE2IiByeD0iNiIgZmlsbD0iIzU3NTE5OSIvPjxnIHRyYW5zZm9ybT0icm90YXRlKDQ1IDY0IDcwKSI+PHJlY3QgeD0iNTciIHk9IjgiIHdpZHRoPSIxNCIgaGVpZ2h0PSIxOCIgcng9IjYiIGZpbGw9IiM1NzUxOTkiLz48L2c+PGNpcmNsZSBjeD0iNjQiIGN5PSI3MCIgcj0iNDgiIGZpbGw9IiM4RTg3RTAiLz48Y2lyY2xlIGN4PSI2NCIgY3k9IjcwIiByPSIzNCIgZmlsbD0iI0VBRTZGQyIvPjxwYXRoIGQ9Ik02NCA3MFY0MmEyOCAyOCAwIDAgMSAyNC4yNTAgNDJaIiBmaWxsPSIjRjJBQjYyIi8+PGNpcmNsZSBjeD0iNjQiIGN5PSI3MCIgcj0iNiIgZmlsbD0iIzU3NTE5OSIvPjwvc3ZnPg==',
)]
class BloxentTrials extends Extension
{
    private const string PATH = 'extensions/Others/BloxentTrials/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'in_menu', 'type' => 'checkbox', 'label' => 'Show "Try it" in the menu of the shop', 'default' => true, 'required' => false],
            ['name' => 'warn', 'type' => 'number', 'label' => 'Remind this many hours before the end', 'default' => 24, 'min_value' => 0, 'max_value' => 240, 'required' => false, 'description' => 'For short ones after three quarters of the time at the earliest. 0: never. The texts stand under Notification Templates.'],
            ['name' => 'refuse', 'type' => 'textarea', 'label' => 'E-mail providers that get none', 'placeholder' => "example.com\nexample.net", 'required' => false, 'description' => 'One in each line, for providers of addresses that last ten minutes. Their subdomains count too.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxtrials', __DIR__.'/resources/views');
        Lang::addNamespace('bxtrials', __DIR__.'/lang');
        foreach (['index' => Index::class, 'start' => Start::class, 'mine' => Mine::class] as $name => $class) {
            Livewire::component("bxtrials.$name", $class);
        }
        foreach ([Offer::class, Take::class] as $one) {
            Gate::policy($one, TrialsPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxtrials.view' => 'View trials', 'admin.bxtrials.update' => 'Offer trials, make them longer, end them']);
        Keeper::$settings = ['warn' => (int) ($this->config('warn') ?? 24), 'refuse' => array_values(array_filter(array_map(fn (string $one): string => ltrim(strtolower(trim($one)), '@.'), preg_split('/[\s,;]+/', (string) $this->config('refuse')))))];

        Route::middleware('web')->group(function (): void {
            Route::get('/try', Index::class)->name('bxtrials.index');
            Route::middleware('auth')->group(function (): void {
                Route::get('/try/{offer}', Start::class)->name('bxtrials.start')->whereNumber('offer');
                Route::get('/account/trials', Mine::class)->name('bxtrials.mine');
            });
        });
        Event::listen('navigation', fn (): ?array => ($this->config('in_menu') ?? true) && Offer::shown()->isNotEmpty() ? ['name' => __('bxtrials::t.try_it'), 'url' => route('bxtrials.index'), 'icon' => 'ri-timer', 'params' => [], 'priority' => 25] : null);
        Event::listen('navigation.account', fn (): array => ['name' => __('bxtrials::t.mine'), 'url' => route('bxtrials.mine'), 'icon' => 'ri-timer', 'params' => [], 'priority' => 32, 'condition' => Auth::check() && Take::where('user_id', Auth::id())->exists()]);
        Event::listen('pages.dashboard', fn (): ?array => ($takes = Take::open(Auth::user()))->isNotEmpty() ? ['view' => view('bxtrials::board', ['takes' => $takes])] : null);

        // A trial has no price to compare with: a larger size for nothing must not be possible.
        Event::listen('eloquent.creating: '.ServiceUpgrade::class, function (ServiceUpgrade $upgrade): void {
            if (Take::where('service_id', $upgrade->service_id)->whereIn('state', Take::OPEN)->exists()) {
                throw new DisplayException(__('bxtrials::t.no_upgrade'));
            }
        });
        Event::listen('eloquent.updated: '.Service::class, fn (Service $service) => Keeper::changed($service));
        Event::listen(Paid::class, fn (Paid $event) => Keeper::paid($event->invoice));
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Keeper::run())->name('bxtrials')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        Keeper::handOver();
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
