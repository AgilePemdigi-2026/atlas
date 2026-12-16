<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'google_id', 'llm_base_url', 'llm_model', 'llm_api_key'])]
#[Hidden(['password', 'remember_token', 'llm_api_key'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $primaryKey = 'user_id';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'llm_api_key' => 'encrypted',
        ];
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class, 'user_id');
    }

    /**
     * BYOK config for the generator service (F21), or null when no key is saved.
     *
     * @return array{api_key: string, model: string|null, base_url: string|null}|null
     */
    public function llmConfig(): ?array
    {
        $key = is_string($this->llm_api_key) ? trim($this->llm_api_key) : '';

        if ($key === '') {
            return null;
        }

        $model = is_string($this->llm_model) ? trim($this->llm_model) : '';
        $baseUrl = is_string($this->llm_base_url) ? trim($this->llm_base_url) : '';

        return [
            'api_key' => $key,
            'model' => $model === '' ? null : $model,
            'base_url' => $baseUrl === '' ? null : $baseUrl,
        ];
    }
}
