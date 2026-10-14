<?php

class CleanupHelper
{
    /**
     * Hard cleanup: deletes ALL data and keeps ONLY specified user IDSTs
     *
     * @param array $retainUserIds Array of core_user.idst values to keep
     * @throws Exception
     */
    public static function run(array $retainUserIds = [11840])
    {
        error_reporting(E_ALL);
        ini_set('display_errors', 1);

        if (empty($retainUserIds)) {
            $retainUserIds = [11840];
        }

        if (!in_array(11840, $retainUserIds, true)) {
            $retainUserIds[] = 11840;
        }

        $ids = implode(',', array_map('intval', $retainUserIds));

        sql_start_transaction();

        try {

            /* =====================================================
             * USERS & GROUPS (retain ONLY specified users)
             * ===================================================== */
            sql_query("
                DELETE FROM core_user
                WHERE idst NOT IN ($ids)
            ");

            sql_query("
                DELETE FROM core_group_members
                WHERE idstMember NOT IN ($ids)
            ");

            self::clearTable("core_user_profiledetail");
            self::clearTable("core_user_profileview");
            self::clearTable("core_deleted_user");
            self::clearTable("core_group_user_waiting");

            self::clearTable("core_code_groups");
            self::clearTable("core_fncrole");
            self::clearTable("core_fncrole_lang");
            self::clearTable("core_fncrole_group");
            self::clearTable("core_fncrole_group_lang");
            self::clearTable("core_fncrole_competence");

            /* =====================================================
             * COURSE ENROLLMENTS & USER TRACKING
             * ===================================================== */
            self::clearTable("learning_courseuser");
            self::clearTable("learning_courseuser_deleted");

            self::clearTable("learning_trackingeneral");
            self::clearTable("learning_tracksession");
            self::clearTable("learning_commontrack");

            self::clearTable("learning_testtrack");
            self::clearTable("learning_testtrack_answer");
            self::clearTable("learning_testtrack_page");
            self::clearTable("learning_testtrack_quest");
            self::clearTable("learning_testtrack_times");

            self::clearTable("learning_scorm_tracking");
            self::clearTable("learning_scorm_tracking_history");
            self::clearTable("learning_scorm_items_track");

            self::clearTable("learning_polltrack");
            self::clearTable("learning_polltrack_answer");

            self::clearTable("learning_games_track");
            self::clearTable("learning_materials_track");
            self::clearTable("learning_competence_track");
            self::clearTable("learning_communication_track");

            /* =====================================================
             * COURSES, CATEGORIES & STRUCTURE
             * ===================================================== */
            self::clearTable("learning_course");
            self::clearTable("learning_category");

            self::clearTable("learning_course_editions");
            self::clearTable("learning_course_editions_user");

            self::clearTable("learning_course_date");
            self::clearTable("learning_course_date_day");
            self::clearTable("learning_course_date_user");

            self::clearTable("learning_label");
            self::clearTable("learning_label_course");

            self::clearTable("learning_time_period");
            self::clearTable("learning_class_location");

            /* =====================================================
             * COURSE PATHS & CATALOGUE
             * ===================================================== */
            self::clearTable("learning_coursepath");
            self::clearTable("learning_coursepath_courses");
            self::clearTable("learning_coursepath_user");

            self::clearTable("learning_catalogue");
            self::clearTable("learning_catalogue_entry");

            /* =====================================================
             * COMPETENCE & SKILLS
             * ===================================================== */
            self::clearTable("learning_competence");
            self::clearTable("learning_competence_lang");
            self::clearTable("learning_competence_course");
            self::clearTable("learning_competence_user");

            self::clearTable("learning_competence_category");
            self::clearTable("learning_competence_category_lang");

            /* =====================================================
             * COMMUNICATIONS, FORUMS & RESERVATIONS
             * ===================================================== */
            self::clearTable("learning_communication");
            self::clearTable("learning_communication_access");
            self::clearTable("learning_communication_category");
            self::clearTable("learning_communication_category_lang");

            self::clearTable("learning_forum");
            self::clearTable("learning_forum_access");
            self::clearTable("learning_forumthread");
            self::clearTable("learning_forummessage");
            self::clearTable("learning_forum_notifier");
            self::clearTable("learning_forum_timing");

            self::clearTable("learning_reservation_category");
            self::clearTable("learning_reservation_events");
            self::clearTable("learning_reservation_subscribed");

            /* =====================================================
             * CERTIFICATES
             * ===================================================== */
            self::clearTable("learning_certificate");
            self::clearTable("learning_certificate_assign");
            self::clearTable("learning_certificate_course");
            self::clearTable("learning_certificate_tags");

            self::clearTable("learning_aggregated_cert_assign");
            self::clearTable("learning_aggregated_cert_course");
            self::clearTable("learning_aggregated_cert_coursepath");
            self::clearTable("learning_aggregated_cert_metadata");

            /* =====================================================
             * NEWS, PAGES & KNOWLEDGE BASE
             * ===================================================== */
            self::clearTable("learning_webpages");
            self::clearTable("learning_kb_res");

            self::clearTable("core_newsletter");
            self::clearTable("core_newsletter_sendto");

            self::clearTable("learning_news_internal");
            self::clearTable("learning_prj_news");

            /* =====================================================
             * EVENTS, MESSAGES & RULES
             * ===================================================== */
            self::clearTable("core_event");
            self::clearTable("core_event_property");

            self::clearTable("core_message");
            self::clearTable("core_message_user");

            self::clearTable("core_rules");
            self::clearTable("core_rules_entity");
            self::clearTable("core_rules_log");

            /* =====================================================
             * REPORTING
             * ===================================================== */
            self::clearTable("learning_report_filter");
            self::clearTable("learning_report_queue");
            self::clearTable("learning_report_schedule");
            self::clearTable("learning_report_schedule_recipient");

            /* =====================================================
             * LOGS, AUDIT & RATE LIMITING
             * ===================================================== */
            self::clearAuditLogs();
            self::clearTable("core_rate_limit");
            self::clearTable("core_email_rate_limit");

            /* =====================================================
             * PLUGINS / OPTIONAL TABLES (truncate if exists)
             * ===================================================== */
            self::truncateIfExists("core_failed_emails");

            // Proctoring
            self::truncateIfExists("proctoring_violations");

            // TIGA (Gamification / Quizzes / Polls)
            self::truncateIfExists("learning_tiga_quiz");
            self::truncateIfExists("learning_tiga_quizquest");
            self::truncateIfExists("learning_tiga_quizoptions");
            self::truncateIfExists("learning_tiga_user_quizzes");
            self::truncateIfExists("learning_tiga_user_answers");
            self::truncateIfExists("learning_tiga_userbadges");

            self::truncateIfExists("learning_tiga_poll");
            self::truncateIfExists("learning_tiga_polloptions");
            self::truncateIfExists("learning_tiga_pollvotes");
            self::truncateIfExists("learning_tiga_pollquiz_users");

            self::truncateIfExists("learning_tiga_points");
            self::truncateIfExists("learning_tiga_levels");
            self::truncateIfExists("learning_tiga_leaderboard");
            self::truncateIfExists("learning_tiga_comments");
            self::truncateIfExists("learning_tiga_notification");

            // Support Tickets
            self::truncateIfExists("core_tickets");
            self::truncateIfExists("core_ticket_attachments");
            self::truncateIfExists("core_ticket_responses");

            sql_commit();
            return true;

        } catch (Exception $e) {
            sql_rollback();
            throw $e;
        }
    }

    private static function truncateIfExists(string $table): void
    {
        self::log("Plugin table check: {$table}");

        if (isMssql()) {

            $res = sql_query("
            SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = '" . addslashes($table) . "'
        ");

            if (!sql_num_rows($res)) {
                self::log("↷ {$table} does not exist, skipping");
                return;
            }

            try {
                sql_query("TRUNCATE TABLE [$table]");
                self::log("✔ {$table} truncated (MSSQL)");
            } catch (Exception $e) {
                self::log("⚠ TRUNCATE failed for {$table}, falling back to DELETE");
                sql_query("DELETE FROM [$table]");
                self::log("✔ {$table} deleted via DELETE");
            }

        } else {
            // MySQL / MariaDB

            $res = sql_query("
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = '" . addslashes($table) . "'
            LIMIT 1
        ");

            if (!sql_num_rows($res)) {
                self::log("↷ {$table} does not exist, skipping");
                return;
            }

            sql_query("TRUNCATE TABLE `$table`");
            self::log("✔ {$table} truncated (MySQL)");
        }
    }

    private static function countRows(string $table): ?int
    {
        try {
            if (isMssql()) {
                $res = sql_query("SELECT COUNT(*) AS c FROM [$table]");
            } else {
                $res = sql_query("SELECT COUNT(*) AS c FROM `$table`");
            }

            $row = sql_fetch_assoc($res);
            return (int) $row['c'];

        } catch (Exception $e) {
            self::log("Error in Table {$table}");
            return null;
        }
    }


    /**
     * The audit log of this site only. On a multi-tenant installation the table holds every tenant's entries, which a
     * cleanup of one site must not touch.
     */
    private static function clearAuditLogs(): void
    {
        $scope = \FormaLms\lib\Audit\AuditTenantScope::readCondition('');
        if ($scope === '') {
            self::clearTable('core_auditlogs');

            return;
        }
        self::log('Clearing table: core_auditlogs, this site only' . $scope);
        sql_query('DELETE FROM core_auditlogs WHERE 1 = 1' . $scope);
    }

    private static function clearTable(string $table): void
    {
        $before = self::countRows($table);
        self::log("Clearing table: {$table} (before={$before})");

        if (isMssql()) {
            sql_query("DELETE FROM [$table]");
        } else {
            sql_query("DELETE FROM `$table`");
        }

        $after = self::countRows($table);
        self::log("✔ {$table} cleared (after={$after})");
    }


    private static function log(string $message): void
    {
        $ts = date('Y-m-d H:i:s');
        $line = "[$ts] $message";

        if (php_sapi_name() === 'cli') {
            // CLI-safe
            echo $line . PHP_EOL;
        } else {
            // Browser-safe (URL friendly)
            echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . "<br>";
            @ob_flush();
            @flush();
        }
    }


}
