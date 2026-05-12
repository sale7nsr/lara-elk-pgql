<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Comment;
use Illuminate\Database\Eloquent\Factories\Factory;

class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        return [
            'article_id'   => Article::factory(),
            'author_name'  => $this->faker->name(),
            'author_email' => $this->faker->safeEmail(),
            'body'         => $this->faker->paragraph(4),
        ];
    }
}
