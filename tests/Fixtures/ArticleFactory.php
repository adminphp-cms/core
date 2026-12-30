<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Factories\BuildsContent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    use BuildsContent;

    protected $model = Article::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => ['fr' => 'Une ferme']];
    }
}
