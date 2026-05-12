<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ArticleFactory extends Factory
{
    protected $model = Article::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->sentence(6);

        return [
            'author_id'    => Author::factory(),
            'category_id'  => Category::factory(),
            'title'        => rtrim($title, '.'),
            'slug'         => Str::slug($title).'-'.$this->faker->unique()->numberBetween(1, 1000000),
            'excerpt'      => $this->faker->sentence(20),
            'body'         => collect(range(1, 4))->map(fn () => $this->faker->paragraph(8))->implode("\n\n"),
            'published_at' => $this->faker->dateTimeBetween('-1 year'),
        ];
    }
}
