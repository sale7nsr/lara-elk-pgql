<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Models\Comment;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::factory(8)->create();
        $authors    = Author::factory(15)->create();

        Article::factory(60)
            ->make()
            ->each(function (Article $article) use ($authors, $categories) {
                $article->author_id   = $authors->random()->id;
                $article->category_id = $categories->random()->id;
                $article->save();

                Comment::factory(rand(0, 6))
                    ->for($article)
                    ->create();
            });
    }
}
