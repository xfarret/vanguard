<?php

use App\Providers\AppServiceProvider;
use App\Providers\FeatureServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\ServerConnectionServiceProvider;
use App\Providers\VoltServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;

return [
    AppServiceProvider::class,
    FeatureServiceProvider::class,
    HorizonServiceProvider::class,
    ServerConnectionServiceProvider::class,
    VoltServiceProvider::class,
    SanctumServiceProvider::class,
];
