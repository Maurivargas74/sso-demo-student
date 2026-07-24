<?php

namespace App\Http\Requests\Admin\OAuthClients;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateOAuthClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'redirect_uris' => ['required', 'string'],
            'webhook_url' => ['nullable', 'url', 'max:2048'],
            'system_prefix' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(\.[a-z0-9]+)*$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $redirectUris = $this->redirectUris();

            if ($redirectUris === []) {
                $validator->errors()->add('redirect_uris', 'At least one callback URL is required.');

                return;
            }

            foreach ($redirectUris as $redirectUri) {
                if (! filter_var($redirectUri, FILTER_VALIDATE_URL)) {
                    $validator->errors()->add('redirect_uris', 'Each callback URL must be a valid URL.');

                    return;
                }
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function redirectUris(): array
    {
        return str($this->input('redirect_uris', ''))
            ->replace([PHP_EOL, "\r"], "\n")
            ->explode("\n")
            ->map(fn (string $redirectUri): string => trim($redirectUri))
            ->filter()
            ->values()
            ->all();
    }
}
