<?php

declare(strict_types=1);

namespace App\Http\Requests\QaBoard;

class UpdateThreadRequest extends ContentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('thread'));
    }

    public function rules(): array
    {
        return [
            'certification_id' => ['prohibited'],
            'title' => $this->textRules(200),
            'body' => $this->textRules(5000),
        ];
    }
}
