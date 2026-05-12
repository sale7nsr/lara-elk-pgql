<?php

namespace App\Models;

use App\Search\Searchable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Author extends Model implements Searchable
{
    use HasFactory;

    protected $fillable = ['name', 'email', 'bio'];

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function toSearchArray(): array
    {
        return [
            'id'         => (string) $this->id,
            '_type'      => 'authors',
            'name'       => $this->name,
            'email'      => $this->email,
            'bio'        => $this->bio,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
