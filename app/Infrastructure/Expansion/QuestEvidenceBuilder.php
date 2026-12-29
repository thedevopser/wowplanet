<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\Services\ClientDating;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientVersion;
use App\Infrastructure\Reference\WagoClient;

/**
 * Dates the quests from the clients pinned in the manifest. It reads neither the database nor
 * the catalogue: the same manifest gives the same evidence on any machine.
 */
final readonly class QuestEvidenceBuilder
{
    private const string TABLE = 'QuestV2';

    public function __construct(private WagoClient $wagoClient) {}

    /**
     * @return array<int, BlizzardEvidence>
     */
    public function build(ClientManifest $clientManifest): array
    {
        return new ClientDating(
            array_map($this->contentsOf(...), $clientManifest->retail),
            array_map($this->contentsOf(...), $clientManifest->classic),
        )->evidence();
    }

    private function contentsOf(ClientVersion $clientVersion): ClientContents
    {
        return new ClientContents(
            $clientVersion,
            ClientTableIdentifiers::read(self::TABLE, $this->wagoClient->fetchArchive(self::TABLE, $clientVersion->value)),
        );
    }
}
