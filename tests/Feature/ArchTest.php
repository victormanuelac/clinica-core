<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

arch('app classes use strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('debug helpers and env() are forbidden in application code')
    ->expect(['dd', 'dump', 'var_dump', 'ray', 'env'])
    ->not->toBeUsedIn('App');

arch('enums live cleanly in App\Enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('models extend Eloquent Model')
    ->expect('App\Models')
    ->toExtend(Model::class)
    ->ignoring([
        'App\Models\Concerns',
        'App\Models\Scopes',
        'App\Models\User',
    ]);

arch('domain actions are readonly classes')
    ->expect([
        'App\Actions\Appointments',
        'App\Actions\Audit',
        'App\Actions\Calendar',
        'App\Actions\Catalogs',
        'App\Actions\Clinic',
        'App\Actions\Clinical',
        'App\Actions\Contracts',
        'App\Actions\Integrations',
        'App\Actions\Landlord',
        'App\Actions\Patients',
        'App\Actions\Rips',
        'App\Actions\Specialists',
        'App\Actions\Support',
        'App\Actions\Tenancy',
    ])
    ->toBeReadonly();
