<?php

namespace App\Shared;

use App\Modules\Identity\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Rules are static so that AI proposals are validated by exactly the same rules as the forms. */
abstract class ApiRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    abstract public static function fields(User $user): array;

    public function rules(): array
    {
        return static::rulesFor($this->user(), $this->isMethod('PATCH'));
    }

    public static function rulesFor(User $user, bool $partial = false): array
    {
        $rules = static::fields($user);

        return $partial ? array_map(fn ($r) => ['sometimes', ...$r], $rules) : $rules;
    }

    protected static function owned(string $table, User $user): Exists
    {
        return Rule::exists($table, 'id')->where('user_id', $user->id);
    }
}
