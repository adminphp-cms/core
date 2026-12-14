<?php

namespace AdminPhp\Enums;

use AdminPhp\AdminPhp;

/**
 * What an admin user may do: admins also manage the other admin users,
 * editors work on content only.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Editor = 'editor';

    public function label(): string
    {
        return app(AdminPhp::class)->trans("messages.roles.{$this->value}");
    }
}
