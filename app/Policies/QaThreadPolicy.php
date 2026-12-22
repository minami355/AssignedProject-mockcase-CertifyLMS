<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;
use App\Services\QaBoardAccess;

class QaThreadPolicy
{
    public function __construct(private readonly QaBoardAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin || $this->access->isActive($user);
    }

    public function view(User $user, QaThread $thread): bool
    {
        return $this->access->canView($user, $thread->certification_id);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student && $this->access->isActive($user);
    }

    public function update(User $user, QaThread $thread): bool
    {
        return $this->create($user) && $thread->user_id === $user->id && $this->view($user, $thread);
    }

    public function delete(User $user, QaThread $thread): bool
    {
        // 回答の有無による本人削除制限は DestroyAction で日本語エラーを返す。
        return $user->role === UserRole::Admin || $this->update($user, $thread);
    }

    public function resolve(User $user, QaThread $thread): bool
    {
        return $this->update($user, $thread);
    }

    public function unresolve(User $user, QaThread $thread): bool
    {
        return $this->update($user, $thread);
    }
}
