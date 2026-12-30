<?php

/*
| Messages of the admin API: validation errors, refusals and defaults.
*/

return [
    'roles' => [
        'admin' => 'Administrator',
        'editor' => 'Editor',
    ],
    'defaults' => [
        'updated_at_column' => 'Updated',
        'settings_title' => 'Settings',
    ],
    'session' => [
        'failed' => 'This email and password do not match any account.',
        'throttled' => 'Too many login attempts. Try again in :count second.|Too many login attempts. Try again in :count seconds.',
    ],
    'two_factor' => [
        'required' => 'Turn on two-factor authentication to go on.',
        'cannot_disable' => 'Two-factor authentication is required on this site: it cannot be turned off.',
        'token_refused' => 'This site requires two-factor authentication: turn it on in the admin for this access key to work.',
        'wrong_code' => 'This code is not valid. If it was just used, wait for the next one.',
        'throttled' => 'Too many wrong codes. Try again in :count minute.|Too many wrong codes. Try again in :count minutes.',
        'expired' => 'Too much time has passed. Start again with your password.',
        'changed' => 'Your two-factor authentication changed in the meantime: reload the page.',
    ],
    'account' => [
        'wrong_current_password' => 'The current password is incorrect.',
    ],
    'passwords' => [
        'link_sent' => 'If an account exists for this address, a link has just been sent to it.',
        'link_invalid' => 'This link is no longer valid. Ask for a new one.',
    ],
    'users' => [
        'own_role' => 'You cannot change your own role.',
        'no_pending_invitation' => 'This person has no pending invitation.',
        'own_two_factor' => 'Manage your own two-factor authentication under “My account”.',
        'own_deactivation' => 'You cannot deactivate your own account.',
    ],
    'items' => [
        'locked' => ':name is editing this content right now: your changes cannot be saved.',
        'someone' => 'Someone',
        'preview_failed' => 'The preview could not be shown: :error',
        'reorder_missing' => 'One of the items no longer exists: reload the page.',
        'reorder_parent_first' => 'An item must come after its parent.',
        'reorder_too_deep' => 'Items cannot be nested more than :levels levels deep.',
        'singleton_exists' => 'This content already exists: reload the page to edit it.',
    ],
    'media' => [
        'image_in_use' => 'This image is used by :count content: remove it first.|This image is used by :count contents: remove it first.',
        'file_in_use' => 'This file is used by :count content: remove it first.|This file is used by :count contents: remove it first.',
        'invalid_file' => 'One of the files of :attribute is not valid.',
        'duplicate_file' => ':attribute contains the same file twice.',
        'missing_file' => 'One of the files of :attribute is no longer in the media library.',
        'not_stored' => 'The file could not be saved: the storage of the site refused it. Try again, or tell the person who runs the site.',
        'focal_point_images_only' => 'Only an image has a focal point.',
    ],
    'blocks' => [
        'missing_view' => 'Block “:type” has no view: create resources/views/:path.blade.php',
    ],
    'site' => [
        'edit_link' => 'Edit in the admin',
    ],
];
