<?php

namespace App\Http\Requests;

use App\Rules\GitRepoUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /** @var list<string> Reserved slug (PRD bag. 6.2). */
    public const RESERVED_SLUGS = [
        'panel', 'admin', 'api', 'www', 'mail', 'ai', 'katiber',
        'db', 'ssh', 'ftp', 'status', 'ns1', 'ns2',
    ];

    public function authorize(): bool
    {
        return true; // route sudah di grup auth
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'slug' => [
                'required', 'string',
                'regex:/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])?$/',
                'not_in:'.implode(',', self::RESERVED_SLUGS),
                Rule::unique('projects', 'slug'),
            ],
            'php_version' => ['required', Rule::in(['8.3', '8.4'])],
            'git_repo_url' => ['required', 'string', 'max:255', new GitRepoUrl],
            'git_branch' => ['required', 'string', 'max:100', 'regex:/^(?!-)(?!.*\.\.)[A-Za-z0-9._\/-]+$/', 'not_regex:/[\/\.](\/|\.)*$/'],
            'is_private_repo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'Slug harus huruf kecil/angka/strip, 1-30 karakter, diawali & diakhiri alfanumerik.',
            'slug.not_in' => 'Slug ini termasuk daftar terlarang (reserved).',
            'slug.unique' => 'Slug sudah dipakai project lain.',
        ];
    }
}
