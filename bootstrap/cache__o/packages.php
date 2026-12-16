<?php

return [
    'afatmustafa/blade-hugeicons' => [
        'providers' => [
            0 => 'Afatmustafa\\HugeIcons\\BladeHugeIconsServiceProvider',
        ],
    ],
    'barryvdh/laravel-debugbar' => [
        'aliases' => [
            'Debugbar' => 'Barryvdh\\Debugbar\\Facades\\Debugbar',
        ],
        'providers' => [
            0 => 'Barryvdh\\Debugbar\\ServiceProvider',
        ],
    ],
    'barryvdh/laravel-ide-helper' => [
        'providers' => [
            0 => 'Barryvdh\\LaravelIdeHelper\\IdeHelperServiceProvider',
        ],
    ],
    'blade-ui-kit/blade-icons' => [
        'providers' => [
            0 => 'BladeUI\\Icons\\BladeIconsServiceProvider',
        ],
    ],
    'diglactic/laravel-breadcrumbs' => [
        'aliases' => [
            'Breadcrumbs' => 'Diglactic\\Breadcrumbs\\Breadcrumbs',
        ],
        'providers' => [
            0 => 'Diglactic\\Breadcrumbs\\ServiceProvider',
        ],
    ],
    'jenssegers/agent' => [
        'aliases' => [
            'Agent' => 'Jenssegers\\Agent\\Facades\\Agent',
        ],
        'providers' => [
            0 => 'Jenssegers\\Agent\\AgentServiceProvider',
        ],
    ],
    'laragear/two-factor' => [
        'providers' => [
            0 => 'Laragear\\TwoFactor\\TwoFactorServiceProvider',
        ],
    ],
    'laravel/breeze' => [
        'providers' => [
            0 => 'Laravel\\Breeze\\BreezeServiceProvider',
        ],
    ],
    'laravel/horizon' => [
        'aliases' => [
            'Horizon' => 'Laravel\\Horizon\\Horizon',
        ],
        'providers' => [
            0 => 'Laravel\\Horizon\\HorizonServiceProvider',
        ],
    ],
    'laravel/nightwatch' => [
        'providers' => [
            0 => 'Laravel\\Nightwatch\\NightwatchServiceProvider',
        ],
    ],
    'laravel/pennant' => [
        'aliases' => [
            'Feature' => 'Laravel\\Pennant\\Feature',
        ],
        'providers' => [
            0 => 'Laravel\\Pennant\\PennantServiceProvider',
        ],
    ],
    'laravel/pulse' => [
        'aliases' => [
            'Pulse' => 'Laravel\\Pulse\\Facades\\Pulse',
        ],
        'providers' => [
            0 => 'Laravel\\Pulse\\PulseServiceProvider',
        ],
    ],
    'laravel/reverb' => [
        'aliases' => [
            'Output' => 'Laravel\\Reverb\\Output',
        ],
        'providers' => [
            0 => 'Laravel\\Reverb\\ApplicationManagerServiceProvider',
            1 => 'Laravel\\Reverb\\ReverbServiceProvider',
        ],
    ],
    'laravel/sail' => [
        'providers' => [
            0 => 'Laravel\\Sail\\SailServiceProvider',
        ],
    ],
    'laravel/sanctum' => [
        'providers' => [
            0 => 'Laravel\\Sanctum\\SanctumServiceProvider',
        ],
    ],
    'laravel/socialite' => [
        'aliases' => [
            'Socialite' => 'Laravel\\Socialite\\Facades\\Socialite',
        ],
        'providers' => [
            0 => 'Laravel\\Socialite\\SocialiteServiceProvider',
        ],
    ],
    'laravel/tinker' => [
        'providers' => [
            0 => 'Laravel\\Tinker\\TinkerServiceProvider',
        ],
    ],
    'livewire/livewire' => [
        'aliases' => [
            'Livewire' => 'Livewire\\Livewire',
        ],
        'providers' => [
            0 => 'Livewire\\LivewireServiceProvider',
        ],
    ],
    'livewire/volt' => [
        'providers' => [
            0 => 'Livewire\\Volt\\VoltServiceProvider',
        ],
    ],
    'masmerise/livewire-toaster' => [
        'aliases' => [
            'Toaster' => 'Masmerise\\Toaster\\Toaster',
        ],
        'providers' => [
            0 => 'Masmerise\\Toaster\\ToasterServiceProvider',
        ],
    ],
    'motomedialab/simple-laravel-audit' => [
        'providers' => [
            0 => 'Motomedialab\\SimpleLaravelAudit\\Providers\\SimpleAuditServiceProvider',
        ],
    ],
    'nesbot/carbon' => [
        'providers' => [
            0 => 'Carbon\\Laravel\\ServiceProvider',
        ],
    ],
    'nunomaduro/collision' => [
        'providers' => [
            0 => 'NunoMaduro\\Collision\\Adapters\\Laravel\\CollisionServiceProvider',
        ],
    ],
    'nunomaduro/termwind' => [
        'providers' => [
            0 => 'Termwind\\Laravel\\TermwindServiceProvider',
        ],
    ],
    'pestphp/pest-plugin-laravel' => [
        'providers' => [
            0 => 'Pest\\Laravel\\PestServiceProvider',
        ],
    ],
    'sentry/sentry-laravel' => [
        'aliases' => [
            'Sentry' => 'Sentry\\Laravel\\Facade',
        ],
        'providers' => [
            0 => 'Sentry\\Laravel\\ServiceProvider',
            1 => 'Sentry\\Laravel\\Tracing\\ServiceProvider',
        ],
    ],
    'socialiteproviders/manager' => [
        'providers' => [
            0 => 'SocialiteProviders\\Manager\\ServiceProvider',
        ],
    ],
    'wire-elements/spotlight' => [
        'aliases' => [
            'Spotlight' => 'LivewireUI\\Spotlight\\SpotlightFacade',
        ],
        'providers' => [
            0 => 'LivewireUI\\Spotlight\\SpotlightServiceProvider',
        ],
    ],
];
