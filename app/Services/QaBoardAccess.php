<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** 掲示板だけに適用する利用状態・公開資格・担当範囲の判定。受講登録は要求しない。 */
final class QaBoardAccess
{
    public function isActive(User $user): bool
    {
        return in_array($user->role, [UserRole::Student, UserRole::Coach], true)
            && $user->status === UserStatus::InProgress
            && ! app(PlanExpirationService::class)->isExpired($user);
    }

    public function certifications(User $user): Builder
    {
        $query = Certification::query();
        if ($user->role === UserRole::Admin) {
            return $query;
        }

        if (! $this->isActive($user)) {
            return $query->whereRaw('1 = 0');
        }

        $query->published();
        if ($user->role === UserRole::Coach) {
            $query->assignedTo($user);
        }

        return $query;
    }

    public function canView(User $user, string $certificationId): bool
    {
        return $this->certifications($user)->whereKey($certificationId)->exists();
    }
}
