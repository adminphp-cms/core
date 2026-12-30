{{--
    The quote block of AdminPHP. To change it, write your own in resources/views/blocks/quote.blade.php
    (php artisan vendor:publish --tag=adminphp-blocks copies the three of them there).
--}}
<figure>
    <blockquote>
        <p>{!! nl2br(e($block->translated('quote'))) !!}</p>
    </blockquote>
    @if ($author = $block->translated('author'))
        <figcaption>{{ $author }}</figcaption>
    @endif
</figure>
