<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Infrastructure\Reference\Exceptions\DownloadFailedException;
use Illuminate\Support\Facades\Http;

/**
 * The files of AllTheThings on GitHub, always read at one commit.
 */
final class AttClient
{
    private const string DIRECTORY = 'db/Standard/Categories';

    private const string EXTENSION = '.lua';

    /**
     * It holds the texts of the other files, and no element.
     */
    private const string TEXTS = 'ReferenceDB.lua';

    private const string LICENSE = 'LICENSE';

    /**
     * @return non-empty-list<string>
     */
    public function categories(string $commit): array
    {
        $response = Http::timeout($this->timeout())->get(sprintf('%s/contents/%s', $this->setting('api_url'), self::DIRECTORY), ['ref' => $commit]);

        if (! $response->ok()) {
            throw DownloadFailedException::att(self::DIRECTORY, $commit, $response->status());
        }

        $listed = $response->json('*.name');
        $categories = [];

        foreach (is_array($listed) ? $listed : [] as $file) {
            if (is_string($file) && str_ends_with($file, self::EXTENSION) && $file !== self::TEXTS) {
                $categories[] = basename($file, self::EXTENSION);
            }
        }

        return $categories === [] ? throw DownloadFailedException::attEmpty(self::DIRECTORY, $commit) : $categories;
    }

    public function category(string $commit, string $category): string
    {
        return $this->file($commit, self::DIRECTORY.'/'.$category.self::EXTENSION);
    }

    public function license(string $commit): string
    {
        return $this->file($commit, self::LICENSE);
    }

    private function file(string $commit, string $path): string
    {
        $response = Http::timeout($this->timeout())->get(sprintf('%s/%s/%s', $this->setting('raw_url'), $commit, $path));

        if (! $response->ok()) {
            throw DownloadFailedException::att($path, $commit, $response->status());
        }

        return trim($response->body()) === '' ? throw DownloadFailedException::attEmpty($path, $commit) : $response->body();
    }

    private function setting(string $name): string
    {
        /** @var string $value */
        $value = config('services.att.'.$name);

        return $value;
    }

    private function timeout(): int
    {
        /** @var int $timeout */
        $timeout = config('services.att.timeout');

        return $timeout;
    }
}
