<?php

namespace Plugin\AiCore\Stream;

/**
 * Sends server-sent events to the browser from a controller. The first send opens the stream (so an error before anything is sent can
 * still be an ordinary error response); each event is flushed at once. The request is kept running if the reader goes away, so the
 * answer can be finished and saved, and send() says whether the reader is still there.
 */
final class SseEmitter
{
    /** @var callable|null fn(string $bytes) for tests; the default writes and flushes the output */
    public static $writer = null;

    private $started = false;

    public function started(): bool
    {
        return $this->started;
    }

    /** Opens the stream: the headers, and a first line that makes a proxy that buffers start sending. */
    public function start(): void
    {
        if ($this->started) {
            return;
        }
        $this->started = true;
        // the session is not needed while the answer is written; do not keep the user's other requests waiting for it
        try {
            if (class_exists('\\FormaLms\\lib\\Session\\SessionManager')) {
                $session = \FormaLms\lib\Session\SessionManager::getInstance()->getSession();
                if ($session !== null) {
                    $session->save();
                }
            }
        } catch (\Throwable $e) {
            // the stream works without this
        }
        if (self::$writer === null) {
            ignore_user_abort(true);
            @set_time_limit(0);
            @ini_set('zlib.output_compression', '0');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            if (!headers_sent()) {
                http_response_code(200);
                header('Content-Type: text/event-stream; charset=utf-8');
                header('Cache-Control: no-cache, no-store, no-transform');
                header('X-Accel-Buffering: no');
            }
        }
        $this->write(':' . str_repeat(' ', 2048) . "\n\n");
    }

    /** @return bool false when the reader has gone away */
    public function send(string $event, array $data): bool
    {
        $this->start();

        return $this->write('event: ' . $event . "\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n");
    }

    private function write(string $bytes): bool
    {
        if (self::$writer !== null) {
            return (self::$writer)($bytes) !== false;
        }
        echo $bytes;
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();

        return !connection_aborted();
    }
}
