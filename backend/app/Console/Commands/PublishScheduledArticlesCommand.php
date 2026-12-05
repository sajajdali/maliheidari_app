<?php

namespace App\Console\Commands;

use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\Article;
use App\Domain\Messaging\Models\InboxMessage;
use Illuminate\Console\Command;

class PublishScheduledArticlesCommand extends Command
{
    protected $signature = 'articles:publish-scheduled';

    protected $description = 'Publish scheduled articles whose published_at has passed';

    public function handle(): int
    {
        $articles = Article::query()
            ->where('status', 'scheduled')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->get();

        foreach ($articles as $article) {
            $article->update(['status' => 'published']);
            if ($article->notify_clients) {
                Client::query()->where('status', 'active')->chunkById(200, function ($clients) use ($article) {
                    foreach ($clients as $client) {
                        InboxMessage::create([
                            'client_id' => $client->id,
                            'kind' => 'broadcast',
                            'title' => 'مطلب جدید: '.$article->title,
                            'body' => $article->summary ?: $article->title,
                            'action_url' => '/blog/'.$article->slug,
                            'show_as_popup' => false,
                        ]);
                    }
                });
            }
        }

        $this->info("Published {$articles->count()} scheduled articles.");

        return self::SUCCESS;
    }
}
