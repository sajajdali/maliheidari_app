<?php

namespace App\Domain\Content\Models;

use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Article extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'kind', 'title', 'slug', 'summary', 'body',
        'cover_path', 'video_path', 'video_url', 'duration_sec', 'read_minutes',
        'status', 'published_at', 'audience_filter', 'notify_clients',
        'views_count', 'author_staff_id',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'audience_filter' => 'array',
            'notify_clients' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'author_staff_id');
    }

    public function views(): HasMany
    {
        return $this->hasMany(ArticleView::class);
    }
}
