<?php

declare(strict_types=1);

namespace App\Application\Seo;

use InvalidArgumentException;

/**
 * @phpstan-type IdReference array{'@id': string}
 * @phpstan-type Crumb array{name: string, url: string}
 * @phpstan-type BreadcrumbItemJsonLd array{'@type': string, position: int, name: string, item: string}
 * @phpstan-type BreadcrumbJsonLd array{'@type': string, itemListElement: list<BreadcrumbItemJsonLd>}
 * @phpstan-type OrganizationJsonLd array{'@type': string, '@id': string, name: string, url: string}
 * @phpstan-type WebSiteJsonLd array{'@type': string, '@id': string, name: string, url: string, inLanguage: string, publisher: IdReference}
 * @phpstan-type OfferJsonLd array{'@type': string, price: string, priceCurrency: string}
 * @phpstan-type VideoGameJsonLd array{'@type': string, name: string, gamePlatform: string}
 * @phpstan-type WebApplicationJsonLd array{'@type': string, '@id': string, name: string, url: string, description: string, applicationCategory: string, operatingSystem: string, inLanguage: string, isAccessibleForFree: bool, offers: OfferJsonLd, about: VideoGameJsonLd, publisher: IdReference}
 * @phpstan-type HomeGraphJsonLd array{'@context': string, '@graph': array{OrganizationJsonLd, WebSiteJsonLd, WebApplicationJsonLd}}
 * @phpstan-type WebPageJsonLd array{'@context': string, '@type': string, '@id': string, name: string, url: string, inLanguage: string, isPartOf: IdReference, breadcrumb: BreadcrumbJsonLd}
 * @phpstan-type AboutPageJsonLd array{'@context': string, '@type': string, '@id': string, name: string, url: string, inLanguage: string, isPartOf: IdReference, breadcrumb: BreadcrumbJsonLd, about: IdReference}
 * @phpstan-type Person array{name: string, description: string, image: ?string}
 * @phpstan-type PersonJsonLd array{'@type': string, name: string, description: string, image: ?string}
 * @phpstan-type ProfilePageJsonLd array{'@context': string, '@type': string, name: string, url: string, inLanguage: string, mainEntity: PersonJsonLd, isPartOf: IdReference, about: VideoGameJsonLd, breadcrumb: BreadcrumbJsonLd}
 */
final class StructuredData
{
    public const string CONTEXT = 'https://schema.org';

    public const string SITE_NAME = 'WowPlanet';

    public const string ORGANIZATION_ID_SUFFIX = '/#organization';

    public const string WEBSITE_ID_SUFFIX = '/#website';

    public const string WEB_APPLICATION_ID_SUFFIX = '/#webapp';

    public const string WEB_PAGE_ID_SUFFIX = '#webpage';

    // @pest-mutate-ignore
    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR;

    public static function organizationId(string $siteUrl): string
    {
        return self::assertSiteUrl($siteUrl).self::ORGANIZATION_ID_SUFFIX;
    }

    public static function websiteId(string $siteUrl): string
    {
        return self::assertSiteUrl($siteUrl).self::WEBSITE_ID_SUFFIX;
    }

    /**
     * @return HomeGraphJsonLd
     */
    public static function homeGraph(string $siteUrl, string $language, string $description): array
    {
        $publisher = ['@id' => self::organizationId($siteUrl)];

        return [
            '@context' => self::CONTEXT,
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => self::organizationId($siteUrl),
                    'name' => self::SITE_NAME,
                    'url' => $siteUrl,
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => self::websiteId($siteUrl),
                    'name' => self::SITE_NAME,
                    'url' => $siteUrl,
                    'inLanguage' => $language,
                    'publisher' => $publisher,
                ],
                [
                    '@type' => 'WebApplication',
                    '@id' => $siteUrl.self::WEB_APPLICATION_ID_SUFFIX,
                    'name' => self::SITE_NAME,
                    'url' => $siteUrl,
                    'description' => $description,
                    'applicationCategory' => 'GameApplication',
                    'operatingSystem' => 'Web',
                    'inLanguage' => $language,
                    'isAccessibleForFree' => true,
                    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
                    'about' => self::videoGame(),
                    'publisher' => $publisher,
                ],
            ],
        ];
    }

    /**
     * @param  list<Crumb>  $crumbs
     * @return BreadcrumbJsonLd
     */
    public static function breadcrumb(array $crumbs): array
    {
        throw_if($crumbs === [], InvalidArgumentException::class, 'A breadcrumb needs at least one item.');

        $items = [];

        foreach ($crumbs as $index => $crumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * @param  BreadcrumbJsonLd  $breadcrumb
     * @return WebPageJsonLd
     */
    public static function webPage(string $siteUrl, string $url, string $name, string $language, array $breadcrumb): array
    {
        return [
            '@context' => self::CONTEXT,
            '@type' => 'WebPage',
            '@id' => $url.self::WEB_PAGE_ID_SUFFIX,
            'name' => $name,
            'url' => $url,
            'inLanguage' => $language,
            'isPartOf' => ['@id' => self::websiteId($siteUrl)],
            'breadcrumb' => $breadcrumb,
        ];
    }

    /**
     * @param  BreadcrumbJsonLd  $breadcrumb
     * @return AboutPageJsonLd
     */
    public static function aboutPage(string $siteUrl, string $url, string $name, string $language, array $breadcrumb): array
    {
        return [
            ...self::webPage($siteUrl, $url, $name, $language, $breadcrumb),
            '@type' => 'AboutPage',
            'about' => ['@id' => self::organizationId($siteUrl)],
        ];
    }

    /**
     * @param  Person  $person
     * @param  BreadcrumbJsonLd  $breadcrumb
     * @return ProfilePageJsonLd
     */
    public static function profilePage(string $siteUrl, string $url, string $language, array $person, array $breadcrumb): array
    {
        return [
            '@context' => self::CONTEXT,
            '@type' => 'ProfilePage',
            'name' => $person['name'].' - '.self::SITE_NAME,
            'url' => $url,
            'inLanguage' => $language,
            'mainEntity' => ['@type' => 'Person', ...$person],
            'isPartOf' => ['@id' => self::websiteId($siteUrl)],
            'about' => self::videoGame(),
            'breadcrumb' => $breadcrumb,
        ];
    }

    /**
     * @param  HomeGraphJsonLd|WebPageJsonLd|AboutPageJsonLd|ProfilePageJsonLd  $jsonLd
     */
    public static function encode(array $jsonLd): string
    {
        return json_encode($jsonLd, self::JSON_FLAGS);
    }

    /**
     * @return VideoGameJsonLd
     */
    private static function videoGame(): array
    {
        return ['@type' => 'VideoGame', 'name' => 'World of Warcraft', 'gamePlatform' => 'PC'];
    }

    private static function assertSiteUrl(string $siteUrl): string
    {
        if (preg_match('#^https?://[^/]+(/.*[^/])?$#', $siteUrl) !== 1) {
            throw new InvalidArgumentException(sprintf('Site url must be absolute without a trailing slash, got "%s".', $siteUrl));
        }

        return $siteUrl;
    }
}
