<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Services\QaBoardAccess;

class QaReplyPolicy
{
    public function __construct(private readonly QaBoardAccess $access) {}

    public function create(User $user, QaThread $thread): bool
    {
        return $this->access->isActive($user) && $this->access->canView($user, $thread->certification_id);
    }

    public function update(User $user, QaReply $reply): bool
    {
        return $reply->user_id === $user->id && $this->create($user, $reply->thread);
    }

    public function delete(User $user, QaReply $reply): bool
    {
        return $user->role === UserRole::Admin || $this->update($user, $reply);
    }
}
