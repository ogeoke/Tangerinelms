<?php
// A stand-in for the file service a site can keep its files with (the LMS's fsmethod "fs"): it takes what the LMS's api_sl_upload() sends (a file, its folder, the SCORM flag,
// the token), unpacks a SCORM package, and answers the way the LMS's own SCORM upload reads the answer (status, file path and url). For the demo and its checks only:
// it keeps files in a folder of this machine and serves them from /fsfiles. Switched on by the LMS's config (fsuploadurl pointing at /fsapi/upload).
$__p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$__fsRoot = getenv('DEMO_FS_ROOT') ?: sys_get_temp_dir() . '/demo-fs';
if ($__p === '/fsapi/upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (($_SERVER['HTTP_TANGERINE_LMS_TOKEN'] ?? '') !== 'token' || !isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
        http_response_code(401);
        echo json_encode(['status' => 401, 'error' => 'refused']);
        return true;
    }
    $folder = '/' . trim(str_replace(['..', '\\'], '', (string)($_POST['folder'] ?? '')), '/');
    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)$_FILES['file']['name']));
    $dir = $__fsRoot . $folder;
    if (!is_dir($dir)) { mkdir($dir, 0775, true); }
    move_uploaded_file($_FILES['file']['tmp_name'], $dir . '/' . $name);
    $path = $folder . '/' . $name;
    if (!empty($_POST['scorm']) && $_POST['scorm'] !== 'false' && $_POST['scorm'] !== '0') {
        $zip = new ZipArchive();
        if ($zip->open($dir . '/' . $name) !== true || !$zip->extractTo($dir . '/' . $name . '_content')) {
            echo json_encode(['status' => 422, 'error' => 'not a package']);
            return true;
        }
        $zip->close();
        $path .= '_content';
    }
    $origin = (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
    echo json_encode(['status' => 200, 'file' => ['path' => $path, 'url' => $origin . '/fsfiles' . $path]]);
    return true;
}
if (strpos($__p, '/fsfiles/') === 0) {
    $file = realpath($__fsRoot . substr($__p, 8));
    if ($file !== false && strpos($file, realpath($__fsRoot)) === 0 && is_file($file)) {
        $types = ['html' => 'text/html', 'js' => 'application/javascript', 'css' => 'text/css', 'xml' => 'application/xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'pdf' => 'application/pdf'];
        header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        readfile($file);
    } else {
        http_response_code(404);
    }
    return true;
}
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = $_SERVER['DOCUMENT_ROOT'];
$f = $root . $p;
if ($p !== '/' && is_file($f) && !preg_match('/\.php$/', $p)) { return false; }
if (is_dir($f) && is_file(rtrim($f, '/') . '/index.php') && $p !== '/') { $p = rtrim($p, '/') . '/index.php'; $f = $root . $p; }
if (preg_match('/\.php$/', $p) && is_file($f)) { $_SERVER['SCRIPT_NAME'] = $p; $_SERVER['SCRIPT_FILENAME'] = $f; chdir(dirname($f)); require $f; return true; }
$_SERVER['SCRIPT_NAME'] = '/index.php'; chdir($root); require $root . '/index.php';
