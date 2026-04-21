<?php

namespace App\Enums;

enum InstanceMode: string
{
    case Central = 'central';
    case Branch = 'branch';

    public function label(): string
    {
        return match ($this) {
            self::Central => 'Pusat',
            self::Branch => 'Cabang',
        };
    }
}
