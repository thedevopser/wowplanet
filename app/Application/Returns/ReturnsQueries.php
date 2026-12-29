<?php

declare(strict_types=1);

namespace App\Application\Returns;

use App\Application\Player\LoginOrigin;
use App\Application\Player\LoginTrigger;
use Illuminate\Database\ConnectionInterface;
use stdClass;
use UnexpectedValueException;

/**
 * Counts the visits and the logins of the known players, month by month in the calendar of
 * Paris. An erased player has no line left, so nothing filters them out; the administrator is
 * excluded here. An empty administrator id excludes nobody, no player having one.
 */
final readonly class ReturnsQueries
{
    private const string RETURNING_ACCOUNTS = <<<'SQL'
        SELECT month, COUNT(*) AS value
        FROM (
            SELECT to_char(visited_on, 'YYYY-MM') AS month, bnet_user_id
            FROM player_visit_days
            WHERE visited_on BETWEEN ? AND ? AND bnet_user_id <> ?
            GROUP BY 1, 2
            HAVING COUNT(*) >= 2
        ) AS returning_accounts
        GROUP BY month
        SQL;

    private const string ACTIVE_ACCOUNTS = <<<'SQL'
        SELECT windows.month, COUNT(DISTINCT visits.bnet_user_id) AS value
        FROM unnest(CAST(? AS text[]), CAST(? AS date[]), CAST(? AS date[])) AS windows (month, starts_on, ends_on)
        LEFT JOIN player_visit_days AS visits
            ON visits.visited_on BETWEEN windows.starts_on AND windows.ends_on AND visits.bnet_user_id <> ?
        GROUP BY windows.month
        SQL;

    /**
     * The bounds are converted rather than the column, which keeps the index on `logged_in_at`.
     */
    private const string DATABASE_LOGINS = <<<'SQL'
        SELECT to_char(logged_in_at AT TIME ZONE 'Europe/Paris', 'YYYY-MM') AS month, COUNT(*) AS value
        FROM player_logins
        WHERE logged_in_at >= CAST(? AS timestamp) AT TIME ZONE 'Europe/Paris'
            AND logged_in_at < (CAST(? AS timestamp) + INTERVAL '1 day') AT TIME ZONE 'Europe/Paris'
            AND origin = ? AND "trigger" = ? AND bnet_user_id <> ?
        GROUP BY 1
        SQL;

    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    /**
     * The administrator counts here: their visit right after a release is what opens the measure.
     */
    public function firstVisitDay(): ?string
    {
        $day = $this->connection->scalar('SELECT MIN(visited_on) FROM player_visit_days');

        return is_string($day) ? $day : null;
    }

    /**
     * @return array<string, int>
     */
    public function returningAccounts(ReturnsPeriod $returnsPeriod, string $adminId): array
    {
        return $this->countsByMonth(self::RETURNING_ACCOUNTS, [$returnsPeriod->firstDay(), $returnsPeriod->today, $adminId]);
    }

    /**
     * @return array<string, int>
     */
    public function activeAccounts(ReturnsPeriod $returnsPeriod, string $adminId): array
    {
        $months = $returnsPeriod->months();

        return $this->countsByMonth(self::ACTIVE_ACCOUNTS, [
            $this->arrayLiteral($months),
            $this->arrayLiteral(array_map($returnsPeriod->windowStart(...), $months)),
            $this->arrayLiteral(array_map($returnsPeriod->windowEnd(...), $months)),
            $adminId,
        ]);
    }

    /**
     * @return array<string, int>
     */
    public function databaseLogins(ReturnsPeriod $returnsPeriod, string $adminId): array
    {
        return $this->countsByMonth(self::DATABASE_LOGINS, [
            $returnsPeriod->firstDay(),
            $returnsPeriod->today,
            LoginOrigin::Database->value,
            LoginTrigger::Login->value,
            $adminId,
        ]);
    }

    /**
     * @param  list<string>  $bindings
     * @return array<string, int>
     */
    private function countsByMonth(string $query, array $bindings): array
    {
        $counts = [];

        foreach ($this->connection->select($query, $bindings) as $row) {
            throw_unless(
                $row instanceof stdClass && is_string($row->month) && is_int($row->value),
                UnexpectedValueException::class,
                'A monthly count is not a month and a number.',
            );

            $counts[$row->month] = $row->value;
        }

        return $counts;
    }

    /**
     * @param  list<string>  $values
     */
    private function arrayLiteral(array $values): string
    {
        return '{'.implode(',', $values).'}';
    }
}
