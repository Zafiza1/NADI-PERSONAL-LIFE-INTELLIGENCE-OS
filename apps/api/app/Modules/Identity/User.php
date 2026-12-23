<?php

namespace App\Modules\Identity;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasUuids;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed'];

    public function settings(): HasOne
    {
        return $this->hasOne(UserSettings::class);
    }

    /** Midnight today in the user's own timezone. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->timezone)->startOfDay();
    }
}
