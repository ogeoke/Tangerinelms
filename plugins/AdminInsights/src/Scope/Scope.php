<?php

namespace Plugin\AdminInsights\Scope;

/**
 * What the signed-in administrator is allowed to see. Every report puts these conditions into every query it sends, so a report
 * can never read a learner, a course or a tenant outside them, whatever the question was.
 */
interface Scope
{
    /** @return string SQL to add to a WHERE ("" or " AND ..."): only the learners the administrator may see, for a column that holds a user id */
    public function learners(string $column): string;

    /** @return string SQL to add to a WHERE: only the courses the administrator may see, for a column that holds a course id */
    public function courses(string $column): string;

    /** @return string SQL to add to a WHERE: only rows of the current tenant, for a table and its alias */
    public function tenant(string $table, string $alias): string;

    /** @return array[] id, name, code of the courses the administrator may see, by name */
    public function courseList(): array;
}
