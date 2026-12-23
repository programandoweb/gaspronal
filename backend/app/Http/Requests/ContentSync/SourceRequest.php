<?php

namespace App\Http\Requests\ContentSync;

use Illuminate\Foundation\Http\FormRequest;

class SourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ContentSyncAccess performs the root-only Gate authorization.
    }

    public function rules(): array
    {
        return ['source' => ['required', 'url:https', 'max:2048'],
            'password' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']];
    }
}
