<?php

namespace App\Policies;

/**
 * 工程案例：增删改查。
 */
class ProjectCasePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'project_cases';
    }
}
