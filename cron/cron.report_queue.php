<?php

use Tangerine365\lib\Domain\DomainHandler;

const CORE = true;
const IN_TANGERINE365 = true;
const _deeppath_ = '../';
require dirname(__DIR__,1) . '/base.php';

// initialize
require _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);

if (!function_exists('report_log')) {
    function report_log($string)
    {
        $curtime = date('d-m-Y G:i:s');
    }

}

require_once _adm_ . '/lib/lib.permission.php';
require_once _base_ . '/lib/lib.pagewriter.php';
require_once _lms_ . '/lib/lib.report.php';

$roleid = '/admin/view';
$GLOBALS['user_roles'][$roleid] = true;
$roleid = '/admin/view_all';
$GLOBALS['user_roles'][$roleid] = true;
Lang::set('english');

$base_url = preg_replace('/\/cron\//', '', getCurrentDomain(null, true));
$_SESSION['iscron'] = true;
function process_report_queue($batchSize = 5, $sleepTime = 5) {
    $response = [];
    $reports = sql_query("SELECT * FROM learning_report_queue WHERE report_status = 'pending' LIMIT $batchSize");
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
                report_audit_event('Report Generation', 'Report files generated', 'report.generated', 'report', $reportId, getReportNameById($reportId), true, ['Files' => count($filePaths), 'Run by' => 'Scheduler'], [], [], null, 'scheduler');
            } else {
                updateReportStatus($reportQueueId, 'failed');
                report_audit_event('Report Generation', 'Report files could not be generated', 'report.generation_failed', 'report', $reportId, getReportNameById($reportId), false, ['Run by' => 'Scheduler'], [], [], null, 'scheduler');
            }
        } catch (Exception $e) {
            report_log("Error processing report $reportId: " . $e->getMessage());
            updateReportStatus($reportQueueId, 'failed');
            report_audit_event('Report Generation', 'Report files could not be generated', 'report.generation_failed', 'report', $reportId, getReportNameById($reportId), false, ['Run by' => 'Scheduler', 'Error' => get_class($e)], [], [], null, 'scheduler');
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

        if (file_put_contents($filePath, $fileContent) === false) {
            throw new RuntimeException("Failed to write the file: $filePath");
        }

        return $fileName;
    } catch (Exception $e) {
        report_log("Failed to generate $type report for $reportId: " . $e->getMessage());
        return false;
    }
}



function generateReportContent($type, $reportDetails)
{
    try{
        $reportObj = getReportObject($reportDetails);

        if (!is_object($reportObj)) {
            throw new UnexpectedValueException("Invalid report object.");
        }

        // UTF-8 BOM for CSV files
        $bom = "\xEF\xBB\xBF";
        $meta = '<meta http-equiv="content-type" content="application/xhtml+xml; charset=UTF-8" />';

        $data = unserialize($reportDetails['filter_data']);
        if (!empty($reportDetails['tenant_id'])) {
            $data['tenant_id'] = $reportDetails['tenant_id'];
        }
        switch ($type) {
            case 'csv':
                return $bom . $reportObj->getCSV($data['columns_filter_category'], $data);
            case 'xls':
                return $meta . $reportObj->getXLS($data['columns_filter_category'], $data);
            case 'html':
                return $reportObj->getHTML($data['columns_filter_category'], $data);
            default:
                throw new InvalidArgumentException("Unsupported report type: $type");
        }
    }
    catch (Exception $e){
        return '';
    }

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
    return "report_{$reportId}_{$fileName}_" . date('Y-m-d_H-i-s') . ".$type";
}

function saveReportFiles($reportQueueId, $filePaths)
{
    $serializedPaths = serialize($filePaths);
    sql_query("UPDATE learning_report_queue SET report_status = 'completed', file_path = '$serializedPaths' WHERE id = $reportQueueId");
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
