<?php

namespace App\Modules\Simulation;

use App\Shared\OwnedModel;

class Scenario extends OwnedModel
{
    protected $table = 'simulation_scenarios';

    protected $casts = ['assumptions' => 'array', 'result' => 'array'];
}
