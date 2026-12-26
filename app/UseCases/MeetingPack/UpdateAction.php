<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;

final class UpdateAction
{
    public function __invoke(MeetingPack $plan, User $admin, array $validated): void
    {
        $plan->update(array_merge($validated, [
            'sort_order' => $validated['sort_order'] ?? 0,
            'updated_by_user_id' => $admin->id,
        ]));
    }
}
