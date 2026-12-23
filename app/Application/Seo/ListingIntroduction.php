<?php

declare(strict_types=1);

namespace App\Application\Seo;

use App\Domain\Services\ObtainingSources;
use App\Domain\ValueObjects\ObtainingSource;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Number;
use UnexpectedValueException;

/**
 * The opening sentence of a database listing, written from its figures: how many items, of
 * which collection and scope, and the main ways they are obtained. Without a way the taxonomy
 * can file, the sentence ends before the sources rather than trail off.
 */
final readonly class ListingIntroduction
{
    private const string KEY_PREFIX = 'database.intro.';

    public function __construct(private Translator $translator) {}

    public function compose(ListingFacts $listingFacts): string
    {
        $listing = $this->translate(
            sprintf('%s.%s', $listingFacts->collection->value, $listingFacts->scope->value),
            [
                'count' => (string) Number::format($listingFacts->itemCount, locale: $this->translator->getLocale()),
                'scope' => (string) $listingFacts->scopeLabel,
            ],
        );

        $mainSources = ObtainingSources::main($listingFacts->itemCountsBySource);

        if ($mainSources === []) {
            return $this->translate('without_sources', ['listing' => $listing]);
        }

        return $this->translate('with_sources', ['listing' => $listing, 'sources' => $this->enumerate($mainSources)]);
    }

    /**
     * @param  non-empty-list<ObtainingSource>  $obtainingSources
     */
    private function enumerate(array $obtainingSources): string
    {
        $phrases = array_map(
            fn (ObtainingSource $obtainingSource): string => $this->translate('source.'.$obtainingSource->value),
            $obtainingSources,
        );

        return match (count($phrases)) {
            1 => $phrases[0],
            2 => $this->translate('sources.two', ['first' => $phrases[0], 'second' => $phrases[1]]),
            default => $this->translate('sources.three', ['first' => $phrases[0], 'second' => $phrases[1], 'third' => $phrases[2]]),
        };
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function translate(string $key, array $replace = []): string
    {
        $translation = $this->translator->get(self::KEY_PREFIX.$key, $replace);

        if (! is_string($translation)) {
            throw new UnexpectedValueException(sprintf('Translation key "%s" names a group of lines, not a sentence.', self::KEY_PREFIX.$key));
        }

        return $translation;
    }
}
