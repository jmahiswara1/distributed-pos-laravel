<?php

namespace App\Support;

use App\Enums\InstanceMode;
use App\Models\Branch;
use App\Models\Terminal;
use App\Models\User;

class PosContext
{
    public function mode(): InstanceMode
    {
        return InstanceMode::from(config('pos.instance_mode'));
    }

    public function isCentral(): bool
    {
        return $this->mode() === InstanceMode::Central;
    }

    public function isBranch(): bool
    {
        return $this->mode() === InstanceMode::Branch;
    }

    public function currentBranch(?User $user = null): ?Branch
    {
        if ($user?->branch) {
            return $user->branch;
        }

        if ($this->isBranch()) {
            return Branch::query()
                ->where('code', config('pos.branch_code'))
                ->orWhere('uuid', config('pos.branch_code'))
                ->first();
        }

        return null;
    }

    public function currentTerminal(?User $user = null): ?Terminal
    {
        $branch = $this->currentBranch($user);

        if (! $branch) {
            return null;
        }

        return $branch->terminals()
            ->where('is_active', true)
            ->orderBy('name')
            ->first();
    }
}
