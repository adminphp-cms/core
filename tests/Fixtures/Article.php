<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Concerns\HasBlocks;
use AdminPhp\Concerns\HasPublication;
use AdminPhp\Concerns\HasRelated;
use AdminPhp\Concerns\HasRevisions;
use AdminPhp\Models\Media;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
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
     * @return MorphToMany<Article, $this>
     */
    public function linkedArticles(): MorphToMany
    {
        return $this->relatedTo(self::class, 'related_articles');
    }

    /**
     * @return MorphToMany<Article, $this>
     */
    public function allLinkedArticles(): MorphToMany
    {
        return $this->relatedTo(self::class, 'related_articles', onlyPublished: false);
    }

    /**
     * @return MorphToMany<Tag, $this>
     */
    public function linkedTags(): MorphToMany
    {
        return $this->relatedTo(Tag::class, 'related_articles');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover');
    }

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
