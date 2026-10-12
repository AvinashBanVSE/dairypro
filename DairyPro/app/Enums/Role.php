<?php

declare(strict_types=1);

namespace App\Enums;

final class Role
{
    public const PORTAL_OWNER = 'portal_owner';

    public const BUSINESS_OWNER = 'business_owner';

    public const MANAGER = 'manager';

    public const ACCOUNTANT = 'accountant';

    public const DELIVERY_STAFF = 'delivery_staff';

    public const COUNTER_STAFF = 'counter_staff';

    // Deprecated - use BUSINESS_OWNER instead
    public const OWNER = 'business_owner';
}
