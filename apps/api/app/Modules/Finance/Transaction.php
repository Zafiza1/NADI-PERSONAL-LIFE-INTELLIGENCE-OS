<?php

namespace App\Modules\Finance;

use App\Modules\LifeGraph\IsLifeNode;
use App\Modules\Projects\Goal;
use App\Shared\OwnedModel;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends OwnedModel
{
    use IsLifeNode, SoftDeletes;

    protected $table = 'financial_transactions';

    protected $casts = ['date' => 'date:Y-m-d'];

    protected $hidden = ['user_id', 'deleted_at', 'import_ref'];

    public const WITH = ['account:id,name', 'toAccount:id,name', 'category:id,name', 'goal:id,name'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function toAccount()
    {
        return $this->belongsTo(Account::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    public function nodeType(): string
    {
        return 'transaction';
    }

    public function nodeTitle(): string
    {
        return $this->description;
    }
}
