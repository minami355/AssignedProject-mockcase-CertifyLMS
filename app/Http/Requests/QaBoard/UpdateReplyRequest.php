<?php

declare(strict_types=1);

namespace App\Http\Requests\QaBoard;

class UpdateReplyRequest extends ContentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('reply'));
    }

    public function rules(): array
    {
        return ['body' => $this->textRules(5000)];
    }
}
