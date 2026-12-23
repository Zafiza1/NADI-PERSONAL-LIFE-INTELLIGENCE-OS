<?php

namespace App\Shared;

use App\Modules\Identity\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Base for every personal record. Ownership is enforced in one place: route binding only ever
 * finds records of the signed-in user, so foreign ids answer 404 without revealing they exist.
 */
abstract class OwnedModel extends Model
{
    use HasUuids;

    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id'];

    public static function createFor(User $user, array $attributes): static
    {
        $model = new static($attributes);
        $model->user_id = $user->id;
        $model->save();

        return $model->refresh();
    }

    public static function ownedBy(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where((new static)->getTable().'.user_id', $user->id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolveRouteBindingQuery($query, $value, $field = null): Builder
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->where('user_id', Auth::id());
    }
}
