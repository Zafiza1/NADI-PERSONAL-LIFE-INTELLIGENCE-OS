<?php

namespace App\Modules\Memory;

use Illuminate\Database\Eloquent\Model;

class Decision extends Model
{
    protected $primaryKey = 'memory_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $visible = ['rationale', 'alternatives', 'decided_on', 'review_on'];

    protected $casts = ['decided_on' => 'date:Y-m-d', 'review_on' => 'date:Y-m-d'];
}
