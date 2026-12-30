{{--
    The image block of AdminPHP. To change it, write your own in resources/views/blocks/image.blade.php
    (php artisan vendor:publish --tag=adminphp-blocks copies the three of them there).
--}}
@if ($media = $block->media('image'))
    <figure>
        <x-adminphp::image :media="$media" :alt="$block->translated('alt') ?? ''" />
        @if ($caption = $block->translated('caption'))
            <figcaption>{{ $caption }}</figcaption>
        @endif
    </figure>
@endif
