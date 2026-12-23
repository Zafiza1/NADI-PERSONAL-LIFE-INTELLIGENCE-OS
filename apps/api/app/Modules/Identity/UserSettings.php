<?php

namespace App\Modules\Identity;

use Illuminate\Database\Eloquent\Model;

class UserSettings extends Model
{
    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['user_id'];

    protected $hidden = ['user_id', 'created_at', 'updated_at'];

    protected $casts = ['ai_external_consent' => 'boolean', 'push_details' => 'boolean', 'onboarded_at' => 'datetime'];
}
