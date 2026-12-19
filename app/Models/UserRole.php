<?php

namespace App\Models;

enum UserRole: string
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case Auditor = 'auditor';
}
