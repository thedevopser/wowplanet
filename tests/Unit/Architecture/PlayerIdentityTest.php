<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * The column bnet_user_id is everywhere in queries; as a session key it belongs to
 * CurrentPlayer alone. The other keys are session keys and nothing else.
 */
const IDENTITY_SESSION_READ = '/(?:Session::|session\(\)|->session\(\))[^;]*[\'"]bnet_user_id[\'"]/';

const IDENTITY_ONLY_KEYS = '/[\'"](?:is_admin|blizzard_user_token|bnet_battletag|owned_characters)[\'"]/';

test('only CurrentPlayer reads or writes the identity of the session', function (): void {
    $offenders = [];

    foreach ((new Finder)->files()->in(dirname(__DIR__, 3).'/app')->name('*.php') as $file) {
        if ($file->getFilename() === 'CurrentPlayer.php') {
            continue;
        }

        $source = $file->getContents();

        if (preg_match(IDENTITY_SESSION_READ, $source) === 1 || preg_match(IDENTITY_ONLY_KEYS, $source) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});
