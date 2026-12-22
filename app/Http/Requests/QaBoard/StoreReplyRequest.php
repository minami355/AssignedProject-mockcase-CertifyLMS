<?php

declare(strict_types=1);

namespace App\Http\Requests\QaBoard;

use App\Models\QaReply;

class StoreReplyRequest extends ContentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [QaReply::class, $this->route('thread')]);
    }

    public function rules(): array
    {
        return ['body' => $this->textRules(5000)];
    }
}
