<?php

namespace App\Providers;

use App\Hub\Tickets\ImapMailbox;
use App\Hub\Tickets\Mailbox;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Mailbox::class, fn () => new ImapMailbox((array) config('helpdesk.imap')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');
        //
    }
}
