<?php

defined('IN_FORMA') or exit('Direct access is forbidden');

use Plugin\ScormConverter\Import\CourseScope;
use Plugin\ScormConverter\Import\ScormImporter;
use Plugin\ScormConverter\Input\FileKind;
use Plugin\ScormConverter\Service\ConverterService;
use Plugin\ScormConverter\Storage\PackageStore;
use Plugin\ScormConverter\Support\Settings;

/**
 * The SCORM Converter screen for administrators: choose files (video, audio, PDF, Word, PowerPoint, pictures, text), get one
 * SCORM package to download, and upload that package to a course like any other SCORM package.
 */
class ScormconverterAlmsController extends AlmsController
{
    public const mod_name = 'scormconverter';

    protected $model;

    public function init()
    {
        \Plugin\ScormConverter\Plugin::bootstrap();
        if (!\Plugin\ScormConverter\Plugin::isAvailable() || !Settings::enabled() || !checkPerm('view', true, self::mod_name, 'lms')) {
            http_response_code(403);
            exit('Access denied.');
        }
        $this->model = new ScormconverterAlms();
    }

    public function viewPath()
    {
        return _plugins_ . '/ScormConverter/Features/appLms/admin/views';
    }

    public function show()
    {
        $service = new ConverterService(null, null, null, null, Settings::program('ffmpeg_path', 'ffmpeg'), Settings::program('pdftoppm_path', 'pdftoppm'));
        $this->flash();
        $this->render('show', [
            'token' => $this->token(),
            'maxBytes' => Settings::maxUploadBytes(),
            'version' => Settings::scormVersion(),
            'extensions' => FileKind::extensions(),
            'tools' => $service->capabilities(),
            'maxFiles' => ConverterService::MAX_FILES,
        ]);
    }

    public function convert()
    {
        // PHP drops the whole request when it is larger than post_max_size, so there is no token to check then
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->redirect('show', ['error' => 'The files are larger than this server accepts (' . $this->megabytes(Settings::maxUploadBytes()) . ' MB in all).']);
        }
        $this->post();
        $store = new PackageStore();
        $store->purge(Settings::int('retention_hours', 24, 1, 720));
        $work = null;
        try {
            $work = $store->workDir();
            $files = $this->stageUploads($work);
            $token = PackageStore::newToken();
            @set_time_limit(0);
            $service = new ConverterService(null, null, null, null, Settings::program('ffmpeg_path', 'ffmpeg'), Settings::program('pdftoppm_path', 'pdftoppm'));
            $result = $service->convert($files, $this->lines((string)($_POST['titles'] ?? '')), (string)($_POST['package_title'] ?? ''), [
                'version' => ($_POST['version'] ?? '') === '2004' ? '2004' : '1.2',
                'mediaPercent' => Settings::int('media_percent', 90, 10, 100),
                'pdfMode' => Settings::pdfMode(),
                'pdfConfirmSeconds' => Settings::int('pdf_confirm_seconds', 20, 0, 600),
                'maxPdfPages' => Settings::int('max_pdf_pages', 200, 1, 2000),
            ], $work, $store->zipPath($token));
            $store->save($token, $this->userId(), $this->tenantId(), ['title' => $result['title'], 'bytes' => $result['bytes'], 'version' => $result['version'], 'items' => $result['items'], 'notes' => $result['notes']]);
            \FormaLms\lib\Audit\AuditLog::record('SCORM Package Converted', [
                'summary' => 'SCORM package made from uploaded files', 'event_type' => 'scorm_converter.package_created', 'category' => 'course',
                'context' => ['Files' => (string)count($result['items']), 'SCORM version' => $result['version'], 'Size' => $this->megabytes($result['bytes']) . ' MB', 'Types' => implode(', ', array_unique(array_column($result['items'], 'type')))],
            ]);
            $this->redirect('result', ['token' => $token]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->redirect('show', ['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \FormaLms\lib\Audit\AuditLog::record('SCORM Package Failed', ['summary' => 'The SCORM conversion failed', 'event_type' => 'scorm_converter.error', 'category' => 'course', 'result' => 'failed', 'context' => ['Error' => get_class($e)]]);
            $this->redirect('show', ['error' => 'The files could not be converted right now. Please try again, or try the files one at a time.']);
        } finally {
            if ($work !== null) {
                PackageStore::removeTree($work);
            }
        }
    }

    public function result()
    {
        $token = (string)\FormaLms\lib\Get::req('token', DOTY_ALPHANUM, '');
        $meta = (new PackageStore())->find($token, $this->userId(), $this->tenantId(), Settings::int('retention_hours', 24, 1, 720));
        if ($meta === null) {
            $this->redirect('show', ['error' => 'That package was not found. It may have expired: converted packages are kept for ' . Settings::int('retention_hours', 24, 1, 720) . ' hours.']);
        }
        $canAdd = $this->canAddToCourse();
        $this->flash();
        $this->render('result', [
            'meta' => $meta, 'packageToken' => $token, 'hours' => Settings::int('retention_hours', 24, 1, 720), 'token' => $this->token(),
            'canAdd' => $canAdd, 'courses' => $canAdd ? (new CourseScope())->courses() : [], 'added' => $meta['added'] ?? [],
        ]);
    }

    /** Adds the package to a course as a SCORM learning object, so it need not be downloaded and uploaded again. */
    public function addtocourse()
    {
        $this->post();
        if (!$this->canAddToCourse()) {
            http_response_code(403);
            exit('Access denied.');
        }
        $token = (string)($_POST['package'] ?? '');
        $store = new PackageStore();
        $meta = $store->find($token, $this->userId(), $this->tenantId(), Settings::int('retention_hours', 24, 1, 720));
        if ($meta === null) {
            $this->redirect('show', ['error' => 'That package was not found. It may have expired.']);
        }
        $courseId = (int)($_POST['course_id'] ?? 0);
        foreach ($meta['added'] ?? [] as $done) {
            if ((int)$done['course_id'] === $courseId) {
                $this->redirect('result', ['token' => $token, 'error' => 'This package was already added to that course.']);
            }
        }
        try {
            @set_time_limit(0);
            $made = (new ScormImporter())->import($store->zipPath($token), $courseId, $this->userId(), (string)$meta['title']);
            $store->markAdded($token, ['course_id' => $courseId, 'course' => $made['course']['name'], 'package_id' => $made['package_id'], 'time' => time()]);
            \FormaLms\lib\Audit\AuditLog::record('SCORM Package Added to Course', [
                'summary' => 'SCORM package added to a course by the converter', 'event_type' => 'scorm_converter.added_to_course', 'category' => 'course',
                'resource' => \FormaLms\lib\Audit\AuditLog::resource('course', $courseId, $made['course']['name'], ['label' => 'Course']),
                'context' => ['Package' => (string)$meta['title'], 'SCORM package id' => (string)$made['package_id'], 'Size' => $this->megabytes($made['bytes']) . ' MB'],
            ]);
            $this->redirect('result', ['token' => $token, 'ok' => 'The package was added to the course "' . $made['course']['name'] . '". Open the course to check it and arrange it with the other objects.']);
        } catch (\RuntimeException $e) {
            $this->redirect('result', ['token' => $token, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \FormaLms\lib\Audit\AuditLog::record('SCORM Package Add Failed', ['summary' => 'Adding a SCORM package to a course failed', 'event_type' => 'scorm_converter.error', 'category' => 'course', 'result' => 'failed', 'context' => ['Error' => get_class($e)]]);
            $this->redirect('result', ['token' => $token, 'error' => 'The package could not be added to the course right now. Download it and upload it to the course instead.']);
        }
    }

    /** Putting content into a course needs the same permission as changing the course. */
    private function canAddToCourse(): bool
    {
        return (bool)checkPerm('mod', true, 'course', 'lms');
    }

    public function download()
    {
        $token = (string)\FormaLms\lib\Get::req('token', DOTY_ALPHANUM, '');
        $store = new PackageStore();
        $meta = $store->find($token, $this->userId(), $this->tenantId(), Settings::int('retention_hours', 24, 1, 720));
        if ($meta === null) {
            http_response_code(404);
            exit('Not found.');
        }
        $file = $store->zipPath($token);
        $name = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$meta['title']) ?: ''), '-');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . ($name !== '' ? substr($name, 0, 60) : 'scorm-package') . '-scorm.zip"');
        header('Content-Length: ' . filesize($file));
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    /**
     * Moves the uploaded files into the work folder and checks what PHP says about each upload.
     *
     * @return array[] each: original (the name from the browser), path
     */
    private function stageUploads(string $work): array
    {
        $upload = $_FILES['files'] ?? null;
        if (!$upload || !is_array($upload['name'] ?? null)) {
            throw new \InvalidArgumentException('Choose at least one file.');
        }
        $files = [];
        $total = 0;
        foreach ($upload['name'] as $i => $name) {
            if ((string)$name === '' && (int)($upload['error'][$i] ?? 0) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $error = (int)($upload['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) {
                throw new \InvalidArgumentException('"' . mb_substr((string)$name, 0, 80) . '" could not be uploaded' . ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE ? ': it is larger than this server accepts.' : '. Please try again.'));
            }
            $total += (int)$upload['size'][$i];
            if ($total > Settings::maxUploadBytes()) {
                throw new \InvalidArgumentException('The files are larger than the limit of ' . $this->megabytes(Settings::maxUploadBytes()) . ' MB in all.');
            }
            $path = $work . DIRECTORY_SEPARATOR . 'upload' . count($files);
            if (!is_uploaded_file($upload['tmp_name'][$i]) || !move_uploaded_file($upload['tmp_name'][$i], $path)) {
                throw new \RuntimeException('An uploaded file could not be read.');
            }
            $files[] = ['original' => (string)$name, 'path' => $path];
        }

        return $files;
    }

    /** @return string[] non-empty lines */
    private function lines(string $text): array
    {
        return array_map('trim', preg_split('/\R/u', mb_substr($text, 0, 5000)) ?: []);
    }

    private function megabytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 1, '.', '');
    }

    private function tenantId(): ?int
    {
        if (!function_exists('isCloudInstance') || !isCloudInstance() || !function_exists('getCurrentTenantId')) {
            return null;
        }
        $id = getCurrentTenantId();

        return $id !== null && (int)$id > 0 ? (int)$id : null;
    }

    /** A request that changes something must be a POST from the screen that holds the session token. */
    private function post(): void
    {
        $token = (string)($_POST['token'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' || !hash_equals($this->token(), $token)) {
            http_response_code(400);
            exit('Invalid request. Go back and try again.');
        }
    }

    private function token(): string
    {
        if (empty($_SESSION['scormconverter_token'])) {
            $_SESSION['scormconverter_token'] = bin2hex(random_bytes(16));
        }

        return (string)$_SESSION['scormconverter_token'];
    }

    private function userId(): int
    {
        $id = (int)\FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        if ($id <= 0) {
            http_response_code(401);
            exit('Authentication required.');
        }

        return $id;
    }

    private function redirect(string $action, array $query = []): void
    {
        $_SESSION['scormconverter_flash'] = array_intersect_key($query, ['ok' => 1, 'error' => 1]);
        unset($query['ok'], $query['error']);
        Util::jump_to('index.php?r=alms/scormconverter/' . $action . ($query ? '&' . http_build_query($query) : ''));
    }

    private function flash(): void
    {
        $flash = $_SESSION['scormconverter_flash'] ?? [];
        unset($_SESSION['scormconverter_flash']);
        if (!empty($flash['ok'])) {
            UIFeedback::info(htmlspecialchars((string)$flash['ok'], ENT_QUOTES, 'UTF-8'));
        }
        if (!empty($flash['error'])) {
            UIFeedback::error(htmlspecialchars((string)$flash['error'], ENT_QUOTES, 'UTF-8'));
        }
    }
}
