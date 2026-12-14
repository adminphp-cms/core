<?php

return [
    'title' => 'Users',
    'roles' => [
        'editor' => 'Editor',
        'admin' => 'Administrator',
    ],
    'index' => [
        'description' => 'The people who can access the admin, and what they can do there.',
        'invite' => 'Invite',
        'count' => ':count user|:count users',
        'search_label' => 'Search users',
        'columns' => [
            'role' => 'Role',
            'status' => 'Status',
            'last_login' => 'Last login',
        ],
        'you' => 'You',
        'never' => 'Never',
        'no_match' => 'No results for “:search”.',
    ],
    'statuses' => [
        'active' => 'Active',
        'invited' => 'Invitation sent',
        'deactivated' => 'Deactivated',
    ],
    'dialog' => [
        'title_invite' => 'Invite a user',
        'title_edit' => 'Edit user',
        'lead_invite' => 'They will receive an email with a link to choose their password. The link is valid for 7 days.',
        'role' => 'Role',
        'own_role_hint' => 'You cannot change your own role.',
        'role_descriptions' => [
            'editor' => 'Creates, edits and publishes content.',
            'admin' => 'Like an editor, and manages users.',
        ],
        'resend_invitation' => 'Resend invitation',
        'send_invitation' => 'Send invitation',
        'reactivate' => 'Reactivate',
        'deactivate' => 'Deactivate',
        'save_failed' => 'Saving failed. Try again.',
        'invitation_sent' => 'Invitation sent to :email',
        'invitation_resent' => 'Invitation resent to :email',
        'saved' => 'Changes saved',
        'activated' => ':name can log in again',
        'deactivated' => ':name can no longer log in',
    ],
];
