<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSymfonyBundle\Tests\Unit\Routing;

use AlexandreBulete\DddFoundation\Infrastructure\Locale\ConfiguredLocales;
use AlexandreBulete\DddSymfonyBundle\Routing\LocalizedRouteLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class LocalizedRouteLoaderTest extends TestCase
{
    #[Test]
    public function one_language_leaves_the_routes_alone(): void
    {
        $routes = $this->load([], 'fr');

        // Ordered by priority, as Symfony matches them.
        self::assertSame(['home', 'admin', 'page'], array_keys($routes->all()));
        self::assertSame('/{slug}', $routes->get('page')?->getPath());
    }

    #[Test]
    public function the_default_language_stays_at_the_root_and_the_others_are_prefixed(): void
    {
        $routes = $this->load(['fr', 'en', 'pt_BR'], 'fr');

        self::assertSame('/', $routes->get('home.fr')?->getPath());
        self::assertSame('/en', $routes->get('home.en')?->getPath());
        self::assertSame('/pt-br/{slug}', $routes->get('page.pt_BR')?->getPath());
        // Not marked: the back office has no language in its address.
        self::assertSame('/admin', $routes->get('admin')?->getPath());
        self::assertNull($routes->get('page'));
        self::assertSame(-100, $routes->getPriority('page.en'));
    }

    #[Test]
    public function an_address_follows_the_language_it_is_asked_in(): void
    {
        $routes = $this->load(['fr', 'en'], 'fr');

        $matched = (new UrlMatcher($routes, new RequestContext()))->match('/en/about');
        // The matcher answers with the route's own name, not the localized copy's.
        self::assertSame(['en', 'page'], [$matched['_locale'], $matched['_route']]);

        $context = new RequestContext();
        $context->setParameter('_locale', 'en');
        self::assertSame('/en/about', (new UrlGenerator($routes, $context))->generate('page', ['slug' => 'about']));
        self::assertSame('/a-propos', (new UrlGenerator($routes, $context))->generate('page', ['slug' => 'a-propos', '_locale' => 'fr']));
    }

    /**
     * @param list<string> $enabled
     */
    private function load(array $enabled, string $default): RouteCollection
    {
        $inner = new class extends Loader {
            public function load(mixed $resource, ?string $type = null): RouteCollection
            {
                $routes = new RouteCollection();
                $routes->add('home', new Route('/', options: [LocalizedRouteLoader::OPTION => true]));
                $routes->add('page', new Route('/{slug}', options: [LocalizedRouteLoader::OPTION => true]), -100);
                $routes->add('admin', new Route('/admin'));

                return $routes;
            }

            public function supports(mixed $resource, ?string $type = null): bool
            {
                return true;
            }
        };

        $routes = (new LocalizedRouteLoader($inner, new ConfiguredLocales($enabled, $default)))->load('kernel');
        self::assertInstanceOf(RouteCollection::class, $routes);

        return $routes;
    }
}
