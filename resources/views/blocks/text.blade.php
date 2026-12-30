{{--
    The text block of AdminPHP. To change it, write your own in resources/views/blocks/text.blade.php
    (php artisan vendor:publish --tag=adminphp-blocks copies the three of them there).
--}}
<div>{{ $block->richText('body') }}</div>
