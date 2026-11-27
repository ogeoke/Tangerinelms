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

function process_report_queue($batchSize = 5, $sleepTime = 5) {
    $response = [];
    $reports = sql_limit_query("SELECT * FROM learning_report_queue WHERE report_status = 'pending' ORDER BY id", 0, (int) $batchSize);
    if($reports && sql_num_rows($reports) == 0){
        $response['success'] = false;
        $response['message'] = 'No record found';
        return $response;
    }
    $no_of_errors=0;
    while($report = sql_fetch_assoc($reports)){
        $reportId = $report['report_id'];
        $reportQueueId = $report['id'];

        updateReportStatus($reportQueueId, 'processing');

        try {
            $filePaths = generateAllReportFiles($reportId);

            if (!empty($filePaths)) {
                saveReportFiles($reportQueueId, $filePaths);
                notifyReportCreator($reportId);
            } else {
                updateReportStatus($reportQueueId, 'failed');
            }
        } catch (\Throwable $e) {
            report_log("Error processing report $reportId: " . $e->getMessage());
            updateReportStatus($reportQueueId, 'failed');
            $no_of_errors++;
        }

        sleep($sleepTime);
    }

    $response['success']= true;
    $response['message'] =  "Processed successfully" . ($no_of_errors > 0 ? " with $no_of_errors errors." : ".");
    return $response;
}

function generateAllReportFiles($reportId)
{
    $filePaths = [];

    foreach (['csv', 'xls', 'html'] as $type) {
        $filePath = generateReportFile($reportId, $type);
        if ($filePath) {
            $filePaths[$type] = $filePath;
        }
    }

    return $filePaths;
}


function generateReportFile($reportId, $type) {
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
    $data = unserialize($reportDetails['filter_data']);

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
        WHERE f.id_filter = '$reportId'
    ";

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
    $serializedPaths = addslashes(serialize($filePaths));
    sql_query("UPDATE learning_report_queue SET report_status = 'completed', file_path = '$serializedPaths', updated_at = " . sql_get_current_date() . " WHERE id = $reportQueueId");
}

/**
 * Builds the CSV, XLS and HTML files of a saved report now, in this request.
 * When it cannot, the report is left pending so that the scheduler tries again.
 *
 * @return bool true when the three files are ready
 */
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
    try {
        $files = generateAllReportFiles($reportId);
    } catch (\Throwable $e) {
        report_log("Instant generation of report $reportId failed: " . $e->getMessage());
        $files = [];
    }

    if (count($files) < 3) {
        updateReportStatus($queueId, 'pending');

        return false;
    }
    saveReportFiles($queueId, $files);
    if ($notify) {
        notifyReportCreator($reportId);
    }

    return true;
}

function updateReportStatus($reportQueueId, $status)
{
    sql_query("UPDATE learning_report_queue SET report_status = '$status' WHERE id = $reportQueueId");
}

function notifyReportCreator($reportId) {
    $mailer = Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();

    $query = "SELECT u.email, u.firstname , r.filter_name AS report_name, rq.file_path, r.filter_data FROM core_user u INNER JOIN learning_report_filter r ON u.idst = r.author JOIN learning_report_queue rq ON rq.report_id = r.id_filter WHERE r.id_filter = $reportId";

    $result = sql_query($query);
    $row = sql_fetch_assoc($result);
    if(!empty($row)){
        $creatorEmail = $row['email'];
        $creatorName = $row['firstname'];
        $reportName = $row['report_name'];
        $file_path = $row['file_path'];
        $filterData = unserialize($row['filter_data']);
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

        $filePaths = unserialize($file_path, ['allowed_classes' => false]);
        $attachment = [];
        foreach($filePaths as $type => $file){
            $attachment[] = _files_. '/common/report/'. $file;
        }

        $emailBody = "
            <p>Hello <b>$creatorName</b>,</p>
            <p>Your requested report <strong>$reportName</strong> (ID: <strong>$reportId</strong>) has been successfully generated and is now ready for download.</p>
            <p>You can find the report attached to this email or access it directly on the <strong>Reports Page</strong> of your dashboard.</p>
            <p>If you encounter any issues, feel free to contact our support team for assistance.</p>
            <p>Thank you!</p>
            <p>Best Regards,</p>
        ";

        $params['use_recipient_aclname'] = true;
        $subject = "Report Ready:: ". strtoupper($reportName);

        $mailer->SendMail($recipients, $subject, $emailBody, null, $attachment, $params);
    }
}
