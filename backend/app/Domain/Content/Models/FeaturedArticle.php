<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeaturedArticle extends Model
{
    protected $primaryKey = 'day';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['day', 'article_id', 'set_by_staff_id'];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
