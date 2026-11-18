<?php

/*
 * ProctorPro: browser endpoints (ajax.server.php?r=lms/proctorpro/<task>) and the review page.
 *
 * Every write endpoint needs: POST, the page signature (X-Signature), a logged-in user and,
 * except start, the session token (X-ProctorPro-Token) of an active session owned by that user.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _plugins_ . '/ProctorPro/Features/lib/lib.proctorpro.php';

use Plugin\ProctorPro\ProctorPro;

class ProctorproLmsController extends LmsController
{
    public const END_REASONS = ['submitted', 'saved_for_later', 'left_exam', 'auto_submitted', 'error'];

    public function viewPath()
    {
        return _plugins_ . '/ProctorPro/Features/appLms/views';
    }

    // ------------------------------------------------------------- endpoints

    public function start()
    {
        $this->handle(function () {
            $this->guardRequest();
            $body = $this->jsonBody();
            $idTrack = (int) ($body['idTrack'] ?? 0);
            [$owner, $idTest] = sql_fetch_row(sql_query('SELECT idUser, idTest FROM %lms_testtrack WHERE idTrack = ' . $idTrack)) ?: [0, 0];
            if ($idTrack <= 0 || (int) $owner !== $this->userId()) {
                throw new InvalidArgumentException('Not your test attempt');
            }
            $config = ProctorPro::testConfig((int) $idTest);
            if ($config === null) {
                throw new InvalidArgumentException('This test is not proctored');
            }

            // the test decides which checks run, not the browser
            $embedding = null;
            $reference = null;
            if (array_intersect(['identity', 'face'], $config['detectors'])) {
                $embedding = $body['embedding'] ?? null;
                if (!is_array($embedding) || count($embedding) < 64 || count($embedding) > 4096 || array_filter($embedding, static fn ($v) => !is_numeric($v))) {
                    throw new InvalidArgumentException('A face enrolment is required');
                }
                $reference = is_string($body['reference'] ?? null) ? $body['reference'] : null;
            }

            $session = ProctorPro::startSession($idTrack, $this->userId(), (int) $idTest, $config['detectors'], $embedding, $reference);

            return [
                'session_id' => (int) $session['id'],
                'token' => $session['token'],
                'detectors' => $config['detectors'],
                'auto_submit_after' => $config['auto_submit_after'],
            ];
        });
    }

    public function chunk()
    {
        $this->handle(function () {
            $session = $this->guardSession((int) ($_POST['session_id'] ?? 0));
            if (!isset($_FILES['chunk']) || $_FILES['chunk']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['chunk']['tmp_name'])) {
                throw new InvalidArgumentException('Chunk upload failed');
            }
            ProctorPro::storeChunk(
                $session,
                (string) ($_POST['kind'] ?? ''),
                (int) ($_POST['segment'] ?? 0),
                (int) ($_POST['index'] ?? -1),
                (int) ($_POST['offset_ms'] ?? 0),
                $_FILES['chunk']['tmp_name'],
                (string) ($_POST['sha256'] ?? '')
            );
            ProctorPro::heartbeat($session);

            return ['stored' => true];
        });
    }

    public function heartbeat()
    {
        $this->handle(function () {
            $session = $this->guardSession((int) ($this->jsonBody()['session_id'] ?? 0));
            ProctorPro::heartbeat($session);

            return ['status' => 'active'];
        });
    }

    public function violation()
    {
        $this->handle(function () {
            $body = $this->jsonBody();
            $session = $this->guardSession((int) ($body['session_id'] ?? 0));
            $snapshot = is_string($body['snapshot'] ?? null) ? $body['snapshot'] : null;

            return ProctorPro::recordViolation($session, (string) ($body['type'] ?? ''), (string) ($body['detail'] ?? ''), (int) ($body['offset_ms'] ?? 0), $snapshot);
        });
    }

    public function end()
    {
        $this->handle(function () {
            $body = $this->jsonBody();
            $id = (int) ($body['session_id'] ?? 0);
            $reason = in_array($body['reason'] ?? '', self::END_REASONS, true) ? $body['reason'] : 'left_exam';
            $session = ProctorPro::findSession($id);
            // idempotent: ending an already closed session of the same user succeeds
            if ($session && $session['status'] !== 'active' && (int) $session['id_user'] === $this->userId()) {
                return ['status' => $session['status']];
            }
            $session = $this->guardSession($id);
            ProctorPro::endSession($session, $reason);

            return ['status' => 'ended'];
        });
    }

    // ----------------------------------------------------------------- review

    /** Sessions of one attempt as a table; with id_session, the full detail of that session. */
    public function review()
    {
        $idTrack = (int) \Tangerine365\lib\Get::req('id_track', DOTY_INT, 0);
        $idSession = (int) \Tangerine365\lib\Get::req('id_session', DOTY_INT, 0);
        $sessions = ProctorPro::sessionsForTrack($idTrack);
        if (!$sessions || !ProctorPro::canReview((int) $sessions[0]['id_test'])) {
            echo getErrorUi('No proctoring recording is available for this attempt, or you are not allowed to review it.');

            return;
        }
        $sessions = array_map([ProctorPro::class, 'closeIfStale'], $sessions);

        [$firstName, $lastName, $userid] = sql_fetch_row(sql_query('SELECT firstname, lastname, userid FROM %adm_user WHERE idst = ' . (int) $sessions[0]['id_user'])) ?: ['', '', ''];
        [$testTitle] = sql_fetch_row(sql_query('SELECT title FROM %lms_test WHERE idTest = ' . (int) $sessions[0]['id_test'])) ?: [''];
        $data = [
            'idTrack' => $idTrack,
            'learner' => trim("$firstName $lastName") ?: ltrim((string) $userid, '/'),
            'testTitle' => (string) $testTitle,
        ];

        if ($idSession <= 0) {
            $this->render('review', $data + ['sessions' => $sessions]);

            return;
        }

        // sessions are newest first; their number counts from the first one
        foreach ($sessions as $index => $session) {
            if ((int) $session['id'] === $idSession) {
                // the recording is assembled only when someone opens this session
                $session = ProctorPro::finalize($session);
                $this->render('session', $data + [
                    'number' => count($sessions) - $index,
                    'session' => $session,
                    'media' => json_decode((string) $session['media'], true) ?: [],
                    'violations' => ProctorPro::violations((int) $session['id']),
                    'hasReference' => is_file(ProctorPro::dir($session) . '/reference.jpg'),
                ]);

                return;
            }
        }
        echo getErrorUi('This proctoring session does not belong to this attempt.');
    }

    /** Streams a recording, the enrolment photo or a violation snapshot, with Range support for seeking. */
    public function media()
    {
        $session = ProctorPro::findSession((int) \Tangerine365\lib\Get::req('session_id', DOTY_INT, 0));
        $file = (string) \Tangerine365\lib\Get::req('file', DOTY_STRING, '');
        if (!$session || !ProctorPro::canReview((int) $session['id_test'])
            || !preg_match('/^((screen|camera)-\d{3}\.webm|reference\.jpg|snap-\d+\.jpg)$/', $file)) {
            http_response_code(404);

            return;
        }
        $path = ProctorPro::dir($session) . '/' . $file;
        if (!is_file($path)) {
            http_response_code(404);

            return;
        }

        $size = filesize($path);
        $start = 0;
        $end = $size - 1;
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . (substr($file, -4) === 'webm' ? 'video/webm' : 'image/jpeg'));
        header('Accept-Ranges: bytes');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m)) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $end : min((int) $m[2], $end);
            }
            if ($start > $end) {
                http_response_code(416);
                header("Content-Range: bytes */$size");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        header('Content-Length: ' . ($end - $start + 1));

        $fh = fopen($path, 'rb');
        fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh)) {
            $buffer = fread($fh, (int) min(65536, $left));
            $left -= strlen($buffer);
            echo $buffer;
            flush();
        }
        fclose($fh);
        exit;
    }

    // ---------------------------------------------------------------- helpers

    private function userId(): int
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();

        return $user->isAnonymous() ? 0 : (int) $user->getIdSt();
    }

    /** The AJAX bootstrap only logs a bad signature, so it is enforced here. */
    private function guardRequest(): void
    {
        $signature = (string) \Tangerine365\lib\Session\SessionManager::getInstance()->getSession()->get('mdsign');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $this->userId() <= 0
            || $signature === '' || !hash_equals($signature, (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''))) {
            throw new DomainException('Forbidden');
        }
    }

    private function guardSession(int $id): array
    {
        $this->guardRequest();
        $session = ProctorPro::authSession($id, strtolower((string) ($_SERVER['HTTP_X_PROCTORPRO_TOKEN'] ?? '')), $this->userId());
        if ($session === null) {
            throw new DomainException('The proctoring session is not active');
        }

        return $session;
    }

    private function jsonBody(): array
    {
        $body = json_decode((string) file_get_contents('php://input'), true);

        return is_array($body) ? $body : [];
    }

    private function handle(callable $action): void
    {
        try {
            $payload = ['success' => true] + $action();
            $code = 200;
        } catch (DomainException $e) {
            $payload = ['success' => false, 'error' => $e->getMessage()];
            $code = 403;
        } catch (InvalidArgumentException $e) {
            $payload = ['success' => false, 'error' => $e->getMessage()];
            $code = 422;
        } catch (Throwable $e) {
            error_log('ProctorPro: ' . $e->getMessage());
            $payload = ['success' => false, 'error' => 'Server error'];
            $code = 500;
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }
}
