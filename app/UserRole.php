<?php

namespace App;

enum UserRole: string
{
    case Teacher = 'teacher';
    case Student = 'student';

    public function dashboardRoute(): string
    {
        return $this->value.'.dashboard';
    }
}
