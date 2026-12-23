<?php

declare(strict_types=1);

const DISPLAYED_LOGO = 'images/logo.webp';
const DISPLAYED_LOGO_MAX_BYTES = 10 * 1024;
const DISPLAYED_LOGO_PIXELS = 88;

test('it lets the page render before the Wowhead tooltips script runs', function (): void {
    $content = (string) $this->get('/faq')->getContent();

    expect($content)->toContain('<script defer src="https://wow.zamimg.com/js/tooltips.js"></script>')
        ->not->toContain('<script src="https://wow.zamimg.com/js/tooltips.js"></script>');
});

test('the displayed logo weighs less than ten kilobytes', function (): void {
    expect(filesize(public_path(DISPLAYED_LOGO)))->toBeLessThan(DISPLAYED_LOGO_MAX_BYTES);
});

test('the displayed logo stays sharp at twice its 44 pixels on screen', function (): void {
    $size = getimagesize(public_path(DISPLAYED_LOGO));

    expect($size)->not->toBeFalse()
        ->and($size[0] ?? null)->toBe(DISPLAYED_LOGO_PIXELS)
        ->and($size[1] ?? null)->toBe(DISPLAYED_LOGO_PIXELS)
        ->and($size['mime'] ?? null)->toBe('image/webp');
});
