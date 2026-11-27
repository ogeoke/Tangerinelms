<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Report file generation, shared by the report pages (instant generation) and the scheduler (queued generation).
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (!function_exists('report_log')) {
    function report_log($string)
    {
        error_log('[report] ' . $string);
    }
}

/** a "processing" job older than this died with its worker: it is released as failed */
const REPORT_QUEUE_STALE_MINUTES = 30;

/** attachments of the "report ready" email above this total stay on the Reports page (setting report_max_email_size_MB) */
const REPORT_QUEUE_DEFAULT_MAIL_MB = 10;

function process_report_queue($batchSize = 5, $sleepTime = 0) {
    // one worker at a time per installation: the scheduler may start a run while the previous one is still generating
    $lock = @fopen(sys_get_temp_dir() . '/tangerine_report_queue_' . md5(_base_) . '.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);

        return ['success' => true, 'message' => 'Another report generation is still running'];
    }

    try {
        report_queue_recover_stale();
        report_queue_purge_files((int) Tangerine365\lib\Get::sett('report_persistence_days', 30));

        $reports = sql_limit_query("SELECT * FROM learning_report_queue WHERE report_status = 'pending' ORDER BY id", 0, max(1, (int) $batchSize));
        $queue = [];
        while ($reports && ($row = sql_fetch_assoc($reports))) {
            $queue[] = $row;
        }
        // an empty queue is not a failure: the scheduler retries failed runs
        if (empty($queue)) {
            return ['success' => true, 'message' => 'No report to generate'];
        }

        $no_of_errors = 0;
        foreach ($queue as $report) {
            $reportId = (int) $report['report_id'];
            $reportQueueId = (int) $report['id'];
            updateReportStatus($reportQueueId, 'processing');

            try {
                $errors = [];
                $filePaths = generateAllReportFiles($reportId, $errors);
                if (empty($filePaths['csv']) || empty($filePaths['xls'])) {
                    throw new RuntimeException(!empty($errors) ? implode(' ', $errors) : 'The report produced no data.');
                }
                saveReportFiles($reportQueueId, $filePaths);
                // the files are saved: a mail problem must not turn it into a failed run
                try {
                    notifyReportCreator($reportId);
                } catch (\Throwable $mailError) {
                    report_log("Report $reportId was generated but the email could not be sent: " . $mailError->getMessage());
                }
            } catch (\Throwable $e) {
                report_log("Error processing report $reportId: " . $e->getMessage());
                updateReportStatus($reportQueueId, 'failed', $e->getMessage());
                $no_of_errors++;
            }

            if ($sleepTime > 0) {
                sleep($sleepTime);
            }
        }

        return ['success' => true, 'message' => 'Processed successfully' . ($no_of_errors > 0 ? " with $no_of_errors errors." : '.')];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** releases as failed the jobs left "processing" by a worker that died, so they can be generated again */
function report_queue_recover_stale(): void
{
    $cutoff = isMssql() ? 'DATEADD(MINUTE, -' . REPORT_QUEUE_STALE_MINUTES . ', GETDATE())' : 'NOW() - INTERVAL ' . REPORT_QUEUE_STALE_MINUTES . ' MINUTE';
    sql_query("UPDATE learning_report_queue SET report_status = 'failed', error_message = 'Stopped: the job did not finish within "
        . REPORT_QUEUE_STALE_MINUTES . " minutes.', updated_at = " . sql_get_current_date()
        . " WHERE report_status = 'processing' AND updated_at < " . $cutoff);
}

/**
 * Deletes the report files older than $days that no report points to any more (deleted reports, failed writes).
 * The current file of each report is always kept. Checked once an hour.
 */
function report_queue_purge_files(int $days): void
{
    $folder = _base_ . '/' . _folder_files_ . '/common/report';
    if ($days <= 0 || !is_dir($folder)) {
        return;
    }
    $marker = $folder . '/.last_purge';
    if (is_file($marker) && time() - (int) @filemtime($marker) < 3600) {
        return;
    }
    @touch($marker);

    $current = [];
    $res = sql_query('SELECT file_path FROM learning_report_queue WHERE file_path IS NOT NULL');
    while ($res && ($row = sql_fetch_row($res))) {
        foreach ((array) @unserialize((string) $row[0], ['allowed_classes' => false]) as $name) {
            $current[basename((string) $name)] = true;
        }
    }
    foreach (glob($folder . '/report_*') ?: [] as $file) {
        if (is_file($file) && !isset($current[basename($file)]) && filemtime($file) < time() - $days * 86400) {
            @unlink($file);
        }
    }
}

/**
 * The file types to attach, in order of usefulness, while the total stays under $maxBytes.
 *
 * @param array $sizes type => bytes
 *
 * @return array [types to attach, types left out]
 */
function report_queue_pick_attachments(array $sizes, $maxBytes): array
{
    $attach = [];
    $left = [];
    $total = 0;
    foreach (['csv', 'xls', 'pdf', 'html'] as $type) {
        $size = (int) ($sizes[$type] ?? 0);
        if ($size <= 0) {
            continue;
        }
        if ($total + $size <= $maxBytes) {
            $attach[] = $type;
            $total += $size;
        } else {
            $left[] = $type;
        }
    }

    return [$attach, $left];
}

/**
 * @param array $errors filled with one message for each file that could not be made
 * @param bool  $withPdf the PDF is slow to print: the page that generates in its own request leaves it to the first download
 */
function generateAllReportFiles($reportId, &$errors = [], $withPdf = true)
{
    $filePaths = [];

    foreach (['csv', 'xls', 'html'] as $type) {
        $filePath = generateReportFile($reportId, $type, $errors);
        if ($filePath) {
            $filePaths[$type] = $filePath;
        }
    }
    // the PDF is printed from the HTML file just made; an extra, so a report too big to print still succeeds
    if ($withPdf && !empty($filePaths['html']) && ($pdfFile = generatePdfFromHtmlFile($reportId, $filePaths['html']))) {
        $filePaths['pdf'] = $pdfFile;
    }

    return $filePaths;
}

function generatePdfFromHtmlFile($reportId, $htmlFile)
{
    try {
        require_once _lms_ . '/admin/modules/report/report_pdf.php';
        $folder = _base_ . '/' . _folder_files_ . '/common/report';
        $reportDetails = getReportDetails($reportId);

        $pdf = ReportPdf::fromHtml((string) file_get_contents($folder . '/' . basename($htmlFile)), (string) $reportDetails['filter_name']);
        if ($pdf === false) {
            report_log("Report $reportId is too large for PDF, skipped");

            return false;
        }
        $fileName = generateFileName($reportId, $reportDetails['filter_name'], 'pdf');
        if (file_put_contents("$folder/$fileName", $pdf) === false) {
            throw new RuntimeException("Failed to write the file: $folder/$fileName");
        }

        return $fileName;
    } catch (\Throwable $e) {
        report_log("Failed to generate pdf report for $reportId: " . $e->getMessage());

        return false;
    }
}


function generateReportFile($reportId, $type, &$errors = []) {
    $report_store_folder = '/' . _folder_files_ . '/common/report';
    try {
        $reportDetails = getReportDetails($reportId);
        $fileName = generateFileName($reportId, $reportDetails['filter_name'], $type);

        $abs_report_folder = _base_ . $report_store_folder;
        $filePath = "$abs_report_folder/$fileName";

        createReportFolder($abs_report_folder);

        $fileContent = generateReportContent($type, $reportDetails);
        if ($fileContent === false) {
            throw new RuntimeException("The report engine returned nothing for $type");
        }

        if (file_put_contents($filePath, $fileContent) === false) {
            throw new RuntimeException("Failed to write the file: $filePath");
        }

        return $fileName;
    } catch (\Throwable $e) {
        report_log("Failed to generate $type report for $reportId: " . $e->getMessage());
        $errors[] = strtoupper($type) . ': ' . $e->getMessage();
        return false;
    }
}



function generateReportContent($type, $reportDetails)
{
    // the scheduler has no site: it works inside the report's tenant (or the main site), so the shared
    // helpers that scope by tenant (course lists, getTenantQuery) answer for that tenant only
    $cli = PHP_SAPI === 'cli' && class_exists('TenantContext') && function_exists('isCloudInstance') && isCloudInstance();
    if ($cli) {
        // @: the context also sets a cookie, which a command line cannot send
        !empty($reportDetails['tenant_id']) ? @TenantContext::setTenantData((int) $reportDetails['tenant_id']) : @TenantContext::clearTenantData();
    }
    try{
        $reportObj = getReportObject($reportDetails);

        if (!is_object($reportObj)) {
            throw new UnexpectedValueException("Invalid report object.");
        }

        // UTF-8 BOM for CSV files
        $bom = "\xEF\xBB\xBF";

        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        ReportTablePrinter::$title = (string) $reportDetails['filter_name'];
        $data = unserialize($reportDetails['filter_data'], ['allowed_classes' => false]);
        // the report's scope: its tenant, or on a cloud instance 0 = the main site's own users and courses
        if (!empty($reportDetails['tenant_id'])) {
            $data['tenant_id'] = (int) $reportDetails['tenant_id'];
        } elseif (function_exists('isCloudInstance') && isCloudInstance()) {
            $data['tenant_id'] = 0;
        }
        $category = $data['columns_filter_category'];
        switch ($type) {
            case 'csv':
                $content = $reportObj->getCSV($category, $data);
                break;
            case 'xls':
                $content = $reportObj->getXLS($category, $data);
                break;
            case 'html':
                $content = $reportObj->getHTML($category, $data);
                break;
            default:
                throw new InvalidArgumentException("Unsupported report type: $type");
        }
        // nothing matched the filters (no output, or only a sentence instead of a table): still a clean file, saying so
        $text = is_string($content) ? trim(strip_tags(preg_replace('#<(style|head)[^>]*>.*?</\1>#si', '', $content))) : '';
        $isTable = is_string($content) && ($type === 'csv' ? strpos(trim($content), "\n") !== false : stripos($content, '<th') !== false);
        if (!$isTable) {
            $content = report_empty_content($type, $text !== '' && strlen($text) < 200 ? $text : '');
        }

        if ($type === 'xls') {
            // a real workbook: Excel warns about an HTML table named .xls
            require_once _lms_ . '/lib/lib.xlsx.php';

            return report_html_to_xlsx($content, (string) $reportDetails['filter_name']);
        }

        return ($type === 'csv' ? $bom : '') . $content;
    }
    catch (\Throwable $e){
        report_log('Report content failed: ' . $e->getMessage());
        return false;
    }
    finally {
        if ($cli) {
            @TenantContext::clearTenantData();
        }
    }

}


/** the file of a report with no row: the usual header and a sentence */
function report_empty_content($type, $reason = ''): string
{
    $message = 'No records match the filters of this report.' . ($reason !== '' ? ' (' . $reason . ')' : '');
    $printer = new ReportTablePrinter($type);
    if ($type === 'csv') {
        return ReportTablePrinter::csvCell($message) . "\r\n";
    }

    return $printer->get() . '<p>' . $message . '</p>';
}

function getReportObject($reportDetails)
{
    $data = unserialize($reportDetails['filter_data'], ['allowed_classes' => false]);

    if ($reportDetails['file_name']) {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/admin/modules/report/' . $reportDetails['file_name']);
        return new $reportDetails['class_name']($data['id_report']);
    }

    $pluginManager = new PluginManager('Report');
    return $pluginManager->get_plugin($reportDetails['class_name'], [$data['id_report']]);
}

function getReportDetails($reportId)
{
    $query = "
        SELECT r.class_name, r.file_name, r.report_name, f.filter_name, f.filter_data, f.author, f.tenant_id
        FROM %lms_report AS r
        JOIN %lms_report_filter AS f ON r.id_report = f.id_report
        WHERE f.id_filter = " . (int) $reportId;

    $result = sql_query($query);
    return sql_fetch_assoc($result);
}


function createReportFolder($directory)
{
    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException("Failed to create directory: $directory");
        }
    }
}

function generateFileName($reportId, $filterName, $type)
{
    $fileName = preg_replace('/[^A-Za-z0-9 ]/', '_', $filterName);
    $ext = $type === 'xls' ? 'xlsx' : $type; // the "xls" file is an .xlsx workbook
    // a random part: the name of one report's file says nothing about another's
    return "report_{$reportId}_{$fileName}_" . date('Y-m-d_H-i-s') . '_' . bin2hex(random_bytes(8)) . ".$ext";
}

function saveReportFiles($reportQueueId, $filePaths)
{
    $reportQueueId = (int) $reportQueueId;
    // the files of the previous run are replaced, not kept
    $old = sql_fetch_assoc(sql_query("SELECT file_path FROM learning_report_queue WHERE id = $reportQueueId"));
    $oldFiles = !empty($old['file_path']) ? unserialize($old['file_path'], ['allowed_classes' => false]) : [];
    foreach ((array) $oldFiles as $file) {
        if (is_string($file) && !in_array($file, $filePaths, true) && is_file(_files_ . '/common/report/' . basename($file))) {
            @unlink(_files_ . '/common/report/' . basename($file));
        }
    }
    $serializedPaths = report_queue_escape(serialize($filePaths));
    sql_query("UPDATE learning_report_queue SET report_status = 'completed', file_path = '$serializedPaths', error_message = NULL, updated_at = " . sql_get_current_date() . " WHERE id = $reportQueueId");
}

/**
 * Builds the CSV, XLS and HTML files of a saved report now, in this request.
 * When it cannot, the report is left pending so that the scheduler tries again.
 *
 * @return bool true when the three files are ready
 */
/**
 * Prints the PDF of a report from its stored HTML file and adds it to the report's files.
 *
 * @return string|false the PDF file name; '' when there is no HTML file to print from; false when it cannot be printed
 */
function report_add_pdf($reportId)
{
    $reportId = (int) $reportId;
    $row = sql_fetch_assoc(sql_query("SELECT id, report_status, file_path FROM learning_report_queue WHERE report_id = $reportId"));
    $files = ($row['report_status'] ?? '') === 'completed' && !empty($row['file_path']) ? unserialize($row['file_path'], ['allowed_classes' => false]) : [];
    $html = is_array($files) ? basename((string) ($files['html'] ?? '')) : '';
    if ($html === '' || !is_file(_files_ . '/common/report/' . $html)) {
        return '';
    }
    $pdf = generatePdfFromHtmlFile($reportId, $html);
    if ($pdf === false) {
        return false;
    }
    $files['pdf'] = $pdf;
    sql_query("UPDATE learning_report_queue SET file_path = '" . report_queue_escape(serialize($files)) . "' WHERE id = " . (int) $row['id']);

    return $pdf;
}

function report_generate_now($reportId, $notify = true): bool
{
    $reportId = (int) $reportId;
    $row = sql_fetch_assoc(sql_query("SELECT id FROM learning_report_queue WHERE report_id = $reportId"));
    if (empty($row)) {
        sql_query("INSERT INTO learning_report_queue (report_id, report_status) VALUES ($reportId, 'processing')");
        $queueId = (int) sql_insert_id();
    } else {
        $queueId = (int) $row['id'];
        updateReportStatus($queueId, 'processing');
    }

    @set_time_limit(300);
    $errors = [];
    try {
        $files = generateAllReportFiles($reportId, $errors, false);
    } catch (\Throwable $e) {
        report_log("Instant generation of report $reportId failed: " . $e->getMessage());
        $errors[] = $e->getMessage();
        $files = [];
    }

    if (empty($files['csv']) || empty($files['xls']) || empty($files['html'])) {
        updateReportStatus($queueId, 'pending', implode(' ', $errors));

        return false;
    }
    saveReportFiles($queueId, $files);
    if ($notify) {
        notifyReportCreator($reportId);
    }

    return true;
}

/** $error: why the last run failed (kept until a run succeeds) */
function updateReportStatus($reportQueueId, $status, $error = null)
{
    $status = in_array($status, ['pending', 'processing', 'completed', 'failed'], true) ? $status : 'failed';
    $message = $error !== null && $error !== '' ? ", error_message = '" . report_queue_escape(mb_substr(trim((string) $error), 0, 1000)) . "'" : '';
    // updated_at marks when the job started processing: a stale job is found by it
    sql_query("UPDATE learning_report_queue SET report_status = '$status'$message, updated_at = " . sql_get_current_date() . ' WHERE id = ' . (int) $reportQueueId);
}

/** escapes a value for a quoted SQL string, on MSSQL and MySQL (the scheduler has no lib.report.php loaded) */
function report_queue_escape(string $value): string
{
    return isMssql() ? str_replace("'", "''", $value) : sql_escape_string($value);
}

function notifyReportCreator($reportId) {
    $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    $query = "SELECT u.email, u.firstname , r.filter_name AS report_name, rq.file_path, r.filter_data FROM core_user u INNER JOIN learning_report_filter r ON u.idst = r.author JOIN learning_report_queue rq ON rq.report_id = r.id_filter WHERE r.id_filter = " . (int) $reportId;

    $result = sql_query($query);
    $row = sql_fetch_assoc($result);
    if(!empty($row)){
        $creatorEmail = $row['email'];
        $creatorName = htmlspecialchars((string) $row['firstname'], ENT_QUOTES, 'UTF-8');
        $reportName = htmlspecialchars((string) $row['report_name'], ENT_QUOTES, 'UTF-8');
        $file_path = $row['file_path'];
        $filterData = unserialize($row['filter_data'], ['allowed_classes' => false]);
        $recipients = [$creatorEmail];
        if (!empty($filterData['recipient_emails'])) {
            $emails = explode(',', $filterData['recipient_emails']);
            $emails = array_map('trim', $emails);
            foreach ($emails as $email) {
                $email = strtolower($email);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $email;
                }
            }
        }
        $recipients = array_unique($recipients);

        $filePaths = (array) unserialize((string) $file_path, ['allowed_classes' => false]);
        // most mail servers refuse a 40 MB email: attach only while the total stays under the limit
        $sizes = [];
        foreach ($filePaths as $type => $file) {
            $full = _files_ . '/common/report/' . basename((string) $file);
            $sizes[$type] = is_file($full) ? (int) filesize($full) : 0;
        }
        $maxMb = (float) Tangerine365\lib\Get::sett('report_max_email_size_MB', 0) ?: REPORT_QUEUE_DEFAULT_MAIL_MB;
        [$attachTypes, $leftOut] = report_queue_pick_attachments($sizes, $maxMb * 1048576);
        $attachment = [];
        foreach ($attachTypes as $type) {
            $attachment[] = _files_ . '/common/report/' . basename((string) $filePaths[$type]);
        }
        $tooBig = empty($leftOut) ? '' : '<p>' . implode(', ', array_map('strtoupper', $leftOut)) . ' file(s) are too big to attach: download them from the <strong>Reports Page</strong>.</p>';

        $emailBody = "
            <p>Hello <b>$creatorName</b>,</p>
            <p>Your requested report <strong>$reportName</strong> (ID: <strong>$reportId</strong>) has been successfully generated and is now ready for download.</p>
            <p>You can find the report attached to this email or access it directly on the <strong>Reports Page</strong> of your dashboard.</p>
            $tooBig
            <p>If you encounter any issues, feel free to contact our support team for assistance.</p>
            <p>Thank you!</p>
            <p>Best Regards,</p>
        ";

        $params['use_recipient_aclname'] = true;
        $subject = 'Report Ready: ' . mb_strtoupper(preg_replace('/\s+/u', ' ', strip_tags((string) $row['report_name'])));

        $mailer->SendMail($recipients, $subject, $emailBody, null, $attachment, $params);
    }
}
