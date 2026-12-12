<?php

namespace GeminiLabs\SiteReviews\Migrations;

use GeminiLabs\SiteReviews\Contracts\MigrateContract;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;

class Migrate_8_1_0 implements MigrateContract
{
    public function run(): bool
    {
        return $this->backfillMissingPostDateGmt();
    }

    /**
     * Backfill the missing post_date_gmt values.
     */
    public function backfillMissingPostDateGmt(): bool
    {
        $range = $this->dateRange();
        if (2 !== count($range)) {
            return true; // nothing to migrate
        }
        [$minDate, $maxDate] = $range;
        $result = true;
        foreach ($this->offsetPeriods($minDate, $maxDate) as $period) {
            // the SQLite plugin can't read a negative INTERVAL
            $function = $period['offset'] < 0 ? 'DATE_ADD' : 'DATE_SUB';
            $sql = "
                UPDATE table|posts
                SET post_date_gmt = {$function}(post_date, INTERVAL %d SECOND)
                WHERE 1=1
                AND post_type = %s
                AND post_date_gmt = '0000-00-00 00:00:00'
                AND post_date >= %s
                AND post_date < %s
            ";
            $query = glsr(Query::class)->sql($sql,
                abs($period['offset']),
                glsr()->post_type,
                $period['from'],
                $period['to']
            );
            if (false === glsr(Database::class)->dbQuery($query)) {
                glsr_log()->error(
                    sprintf('The missing post_date_gmt of reviews between [%s] and [%s] could not be updated.',
                        $period['from'],
                        $period['to']
                    )
                );
                $result = false;
            }
        }
        return $result;
    }

    /**
     * The min/max post_date of the affected reviews.
     */
    protected function dateRange(): array
    {
        $sql = "
            SELECT MIN(post_date) AS min_date, MAX(post_date) AS max_date
            FROM table|posts
            WHERE 1=1
            AND post_type = %s
            AND post_date_gmt = '0000-00-00 00:00:00'
            AND post_date <> '0000-00-00 00:00:00'
        ";
        $query = glsr(Query::class)->sql($sql, glsr()->post_type);
        $row = glsr(Database::class)->dbGetRow($query, \ARRAY_A);
        if (empty($row['min_date']) || empty($row['max_date'])) {
            return [];
        }
        return [$row['min_date'], $row['max_date']];
    }

    /**
     * The UTC offset periods (i.e. DST transitions) covering the given local
     * datetime range.
     *
     * @return array<array{offset:int, from:string, to:string}>
     */
    protected function offsetPeriods(string $minDate, string $maxDate): array
    {
        $timezone = wp_timezone();
        $begin = (int) strtotime("{$minDate} UTC") - (2 * \DAY_IN_SECONDS);
        $end = (int) strtotime("{$maxDate} UTC") + (2 * \DAY_IN_SECONDS);
        $transitions = $timezone->getTransitions($begin, $end);
        if (empty($transitions)) { // fixed offset timezone
            $transitions = [[
                'offset' => $timezone->getOffset(new \DateTimeImmutable('now', $timezone)),
                'ts' => $begin,
            ]];
        }
        $periods = [];
        foreach ($transitions as $index => $transition) {
            $offset = (int) $transition['offset'];
            $from = ((int) $transition['ts']) + $offset;
            if (isset($transitions[$index + 1])) {
                $next = $transitions[$index + 1];
                // the larger offset includes the times a spring-forward skips
                $to = ((int) $next['ts']) + max($offset, (int) $next['offset']);
            } else {
                $to = $end + $offset;
            }
            $periods[] = [
                'offset' => $offset,
                'from' => gmdate('Y-m-d H:i:s', $from),
                'to' => gmdate('Y-m-d H:i:s', $to),
            ];
        }
        return $periods;
    }
}
