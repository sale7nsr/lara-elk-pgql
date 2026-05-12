<?php

namespace App\Models;

use App\Search\Searchable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model implements Searchable
{
    use HasFactory;

    protected $fillable = ['article_id', 'author_name', 'author_email', 'body'];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function toSearchArray(): array
    {
        $this->loadMissing('article');

        return [
            'id'            => (string) $this->id,
            '_type'         => 'comments',
            'body'          => $this->body,
            'author_name'   => $this->author_name,
            'article_id'    => $this->article_id,
            'article_slug'  => $this->article?->slug,
            'article_title' => $this->article?->title,
            'created_at'    => optional($this->created_at)->toIso8601String(),
            'updated_at'    => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
