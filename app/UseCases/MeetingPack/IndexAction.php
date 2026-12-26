<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class IndexAction
{
    public function __invoke(?string $keyword = null, ?string $status = null): LengthAwarePaginator
    {
        return MeetingPack::query()
            ->when($keyword !== null && $keyword !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($keyword, '%_\\').'%'))
            ->when($status !== null && $status !== '', fn ($query) => $query->where('status', $status))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [MeetingPackStatus::Published->value])
            ->ordered()
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
    }
}
