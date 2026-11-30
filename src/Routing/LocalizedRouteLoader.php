<?php

declare(strict_types=1);

namespace AlexandreBulete\DddSymfonyBundle\Routing;

use AlexandreBulete\DddFoundation\Application\Locale\LocalesInterface;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Puts the site's languages in the address of the routes that ask for it:
 * an import with `options: { ddd_localized: true }`. The default language
 * stays at the root (`/about`), the others are prefixed (`/en/about`).
 *
 * What Symfony's localized prefixes do, with the prefixes drawn from the
 * configured languages instead of written in each import: `about.fr`,
 * `about.en`, and `path('about')` picks the one of the request's language.
 * A site with one language keeps its routes untouched.
 */
final readonly class LocalizedRouteLoader implements LoaderInterface
{
    public const string OPTION = 'ddd_localized';

    public function __construct(
        private LoaderInterface $inner,
        private LocalesInterface $locales,
    ) {}

    public function load(mixed $resource, ?string $type = null): mixed
    {
        $routes = $this->inner->load($resource, $type);
        if (!$routes instanceof RouteCollection || !$this->locales->isMultilingual()) {
            return $routes;
        }

        $default = $this->locales->default();
        $localized = new RouteCollection();
        foreach ($routes->all() as $name => $route) {
            $priority = $routes->getPriority($name) ?? 0;
            if ($route->getOption(self::OPTION) !== true || $route->getDefault('_locale') !== null) {
                $localized->add($name, $route, $priority);

                continue;
            }

            foreach ($this->locales->enabled() as $locale) {
                $code = $locale->value();
                $copy = clone $route;
                if (!$locale->equals($default)) {
                    $prefix = '/' . strtolower(str_replace('_', '-', $code));
                    $copy->setPath($route->getPath() === '/' ? $prefix : $prefix . $route->getPath());
                }
                $copy->setDefault('_locale', $code);
                $copy->setDefault('_canonical_route', $name);
                $copy->setRequirement('_locale', preg_quote($code));
                $localized->add($name . '.' . $code, $copy, $priority);
            }
        }
        foreach ($routes->getResources() as $resource) {
            $localized->addResource($resource);
        }

        return $localized;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $this->inner->supports($resource, $type);
    }

    public function getResolver(): LoaderResolverInterface
    {
        return $this->inner->getResolver();
    }

    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->inner->setResolver($resolver);
    }
}
