<?php

namespace Plugin\Gamification\Reports;

/**
 * One real report's data (M9): filtering, search, sort and paging run in the
 * database for the Db's tenant. $p is the parameter set validated by
 * GamificationReports::normalize() (ids already checked against the
 * tenant); nothing in it selects the tenant.
 *
 * Rows are keyed by the report definition's column keys (plus learner_id
 * and initials for the learner cell), raw values only: the view and the
 * exporters format them (GamificationReports::cellText).
 */
interface ReportProvider
{
    /** How many rows match. */
    public function count(array $p): int;

    /** One page of matching rows, in the requested order. */
    public function page(array $p, int $limit, int $offset): array;

    /**
     * Every matching row, in the requested order, for an export: the
     * membership and order are fixed when the export starts (a packed key
     * snapshot) and the rows are read in chunks, so memory stays bounded and
     * rows created or changed meanwhile can neither enter, repeat nor move.
     *
     * @return iterable<array>
     */
    public function export(array $p): iterable;
}
