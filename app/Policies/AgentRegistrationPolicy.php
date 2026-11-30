<?php

namespace App\Policies;

use App\Models\AgentRegistration;
use App\Models\User;

class AgentRegistrationPolicy
{
    public function update(User $user, AgentRegistration $registration): bool
    {
        return $user->is_owner;
    }
}
