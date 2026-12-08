<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Concerns\HasBlocks;
use AdminPhp\Concerns\HasPublication;
use AdminPhp\Concerns\HasRelated;
use AdminPhp\Concerns\HasRevisions;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

class Article extends Model
{
    use HasBlocks;
    use HasPublication;
    use HasRelated;
    use HasRevisions;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /**
     * @var array<int, string>
     */
    public array $translatable = ['title', 'lead', 'slug'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => Category::class,
            'tags' => 'array',
            'documents' => 'array',
            'is_featured' => 'boolean',
            'event_on' => 'date',
            'event_at' => 'datetime',
            'faq' => 'array',
        ];
    }
}
