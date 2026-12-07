<?php

namespace App\Providers;

use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\InboxMessage;
use App\Services\Push\PushDispatcher;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PushDispatcher::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Real phone notifications: every inbox message (broadcast, auto-rule, renew, article…)
        // and every consultant chat message is pushed to the client's devices.
        InboxMessage::created(fn (InboxMessage $m) => $this->app->make(PushDispatcher::class)->onInboxCreated($m));
        ChatMessage::created(fn (ChatMessage $m) => $this->app->make(PushDispatcher::class)->onChatCreated($m));

        // Send the collected batch after the HTTP response / at the end of a command or queued job.
        $this->app->terminating(fn () => $this->app->make(PushDispatcher::class)->flush());
        Event::listen(JobProcessed::class, fn () => $this->app->make(PushDispatcher::class)->flush());
    }
}
