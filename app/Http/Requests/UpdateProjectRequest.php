<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'git_branch' => ['required', 'string', 'max:100', 'regex:/^(?!-)(?!.*\.\.)[A-Za-z0-9._\/-]+$/', 'not_regex:/[\/\.](\/|\.)*$/'],
        ];
    }
}
