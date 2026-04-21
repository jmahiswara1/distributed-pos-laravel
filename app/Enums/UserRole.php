<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperadminPusat = 'superadmin_pusat';
    case ManagerCabang = 'manager_cabang';
    case Kasir = 'kasir';

    public function label(): string
    {
        return match ($this) {
            self::SuperadminPusat => 'Superadmin Pusat',
            self::ManagerCabang => 'Manager Cabang',
            self::Kasir => 'Kasir',
        };
    }

    public function canAccessCentral(): bool
    {
        return $this === self::SuperadminPusat;
    }

    public function canManageBranch(): bool
    {
        return in_array($this, [self::SuperadminPusat, self::ManagerCabang], true);
    }
}
