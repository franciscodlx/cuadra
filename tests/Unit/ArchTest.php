<?php

/*
| Arquitectura limpia, verificada: domain ← application ← (infrastructure | http) ← providers.
*/

arch('el dominio es PHP puro')
    ->expect('App\Domain')
    ->toOnlyUse(['App\Domain']);

arch('la aplicación solo depende del dominio')
    ->expect('App\Application')
    ->toOnlyUse(['App\Domain', 'App\Application']);

arch('la infraestructura no conoce la capa HTTP')
    ->expect('App\Infrastructure')
    ->not->toUse(['App\Http', 'App\Providers']);

arch('los casos de uso y el dominio son clases finales')
    ->expect(['App\Application\UseCases', 'App\Domain'])
    ->classes()
    ->toBeFinal();

arch('todo usa tipos estrictos')
    ->expect('App')
    ->toUseStrictTypes();

arch('sin funciones de depuración olvidadas')
    ->preset()->php();
