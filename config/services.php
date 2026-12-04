<?php

declare(strict_types=1);

use AlexandreBulete\DddFoundation\Application\Check\ContentCheckerInterface;
use AlexandreBulete\DddFoundation\Application\Check\FindContentChecksHandler;
use AlexandreBulete\DddFoundation\Application\Command\CommandBusInterface;
use AlexandreBulete\DddFoundation\Application\Event\EventDispatcherInterface;
use AlexandreBulete\DddFoundation\Application\Locale\LocalesInterface;
use AlexandreBulete\DddFoundation\Application\Query\QueryBusInterface;
use AlexandreBulete\DddFoundation\Infrastructure\Locale\ConfiguredLocales;
use AlexandreBulete\DddSymfonyBundle\Routing\LocalizedRouteLoader;
use AlexandreBulete\DddSymfonyBundle\Event\SymfonyEventDispatcher;
use AlexandreBulete\DddSymfonyBundle\Messenger\MessengerCommandBus;
use AlexandreBulete\DddSymfonyBundle\Messenger\Authorization\PermissionRegistry;
use AlexandreBulete\DddSymfonyBundle\Messenger\MessengerQueryBus;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\ActorResolverInterface;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\SecurityActorResolver;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\TraceContext;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\Tracer;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\TracingMessageBus;
use AlexandreBulete\DddSymfonyBundle\Messenger\Tracing\TracingMiddleware;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->set(MessengerCommandBus::class)
        ->args([service('command.bus')])
        ->alias(CommandBusInterface::class, MessengerCommandBus::class);

    $services->set(MessengerQueryBus::class)
        ->args([service('query.bus')])
        ->alias(QueryBusInterface::class, MessengerQueryBus::class);

    $services->set(SymfonyEventDispatcher::class)
        ->alias(EventDispatcherInterface::class, SymfonyEventDispatcher::class);

    // ── Languages of the site (framework.default_locale / enabled_locales) ───
    $services->set(ConfiguredLocales::class)
        ->args(['%kernel.enabled_locales%', '%kernel.default_locale%'])
        ->alias(LocalesInterface::class, ConfiguredLocales::class);
    // Routes imported with `options: { ddd_localized: true }` get a language prefix.
    $services->set('ddd.routing.localized_loader', LocalizedRouteLoader::class)
        ->decorate('routing.loader')
        ->args([service('.inner'), service(LocalesInterface::class)]);

    // ── Content checks (ADR: explicit checks): every module's checkers ───────
    $services->set(FindContentChecksHandler::class)
        ->args([tagged_iterator(ContentCheckerInterface::TAG)]);

    // ── Tracing: actor and chain of causes on every message (ADR 0008/0009) ─
    $services->set(TraceContext::class)
        ->tag('kernel.reset', ['method' => 'reset']);

    // Security is optional: without it, nobody is ever signed in and the
    // system is the actor of every chain.
    $services->set(SecurityActorResolver::class)
        ->args([service('security.token_storage')->nullOnInvalid()]);
    $services->alias(ActorResolverInterface::class, SecurityActorResolver::class);

    $services->set(Tracer::class);

    // Stamps at dispatch time, before any middleware: the only moment the cause
    // of a deferred message (DispatchAfterCurrentBusStamp) is still known.
    foreach (['command.bus', 'query.bus'] as $bus) {
        $services->set('ddd.messenger.tracing.' . $bus, TracingMessageBus::class)
            ->decorate($bus)
            ->args([service('.inner'), service(Tracer::class)]);
    }

    // Referenced by id in the bus middleware lists (DddSymfonyBundle::prependExtension()).
    $services->set('ddd.messenger.tracing_middleware', TracingMiddleware::class);

    // ── Authorization (ADR 0008) ─────────────────────────────────────────────
    // Filled by PermissionDiscoveryPass; public for role screens and tooling.
    $services->set(PermissionRegistry::class)
        ->args([[], tagged_iterator('ddd.permission_provider')])
        ->public();
};

