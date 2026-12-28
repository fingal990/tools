<?php

namespace App\Policies;

class PagePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'pages';
    }
}
