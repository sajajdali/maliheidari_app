<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Content\Models\Article;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'conversation_id', 'sender_type', 'sender_id', 'body',
        'attachment_path', 'article_id', 'read_at', 'edited_at', 'deleted_by',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
