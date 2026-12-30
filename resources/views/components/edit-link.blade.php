{{--
    A link of the site to the form of an item in the admin, shown to the users of the admin only.
    Nothing shows to visitors, nor for a model without a module.

    <x-adminphp::edit-link :item="$article" class="…" target="_blank" />

    Its text is in the language of the admin; the content of the component replaces it.
--}}
@props(['item' => null])

@php($adminPhp = app(\AdminPhp\AdminPhp::class))

@if ($item && $adminPhp->canAccess(request()) && $url = $adminPhp->editUrl($item))
    <a href="{{ $url }}" {{ $attributes }}>{{ $slot->isEmpty() ? $adminPhp->trans('messages.site.edit_link') : $slot }}</a>
@endif
