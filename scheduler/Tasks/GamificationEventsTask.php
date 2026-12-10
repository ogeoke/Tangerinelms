<?php

/**
 * The Gamification plugin's event worker, which needed its own OS cron before: processes the queued LMS events into XP,
 * badges and streaks, retries due reward enrolments and allocates waiting challenge gifts.
 *
 * It runs plugins/Gamification/tools/process-events.php in its own PHP process, as that cron did: the script is the
 * worker (it ends with exit() and its exit status says whether it worked), and its own time budget keeps a tick short.
 * The plugin's event leases make a second worker (an old cron line still in place) harmless.
 */
class GamificationEventsTask extends AbstractTask
{
    protected int $intervalMinutes = 1;
    // the next tick (a minute later) is the retry: retrying straight away would only repeat a failure
    protected int $maxRetries = 0;

    public function getName(): string
    {
        return 'Gamification Events Task';
    }

    public function run(): array
    {
        $response = ['success' => true, 'message' => 'The Gamification plugin is not active'];
        if (\PluginManager::is_plugin_active('Gamification')) {
            $response = $this->runWorker();
        }

        $this->lastRunTimestamp = time();
        $this->logLastRunTimestamp();

        return $response;
    }

    private function runWorker(): array
    {
        $root = dirname(__DIR__, 2);
        $script = $root . '/plugins/Gamification/tools/process-events.php';
        // the PHP running the scheduler (e.g. C:\php84\php.exe); started from the LMS root, like the old cron line
        $process = proc_open([PHP_BINARY, $script, 'run'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        if (!is_resource($process)) {
            return ['success' => false, 'message' => 'Could not start the Gamification event worker'];
        }
        $output = trim((string) stream_get_contents($pipes[1]));
        $errors = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        // the worker prints one JSON line of counts when it is done
        return $status === 0
            ? ['success' => true, 'message' => mb_substr($output, 0, 500)]
            : ['success' => false, 'message' => 'Gamification event worker failed (exit ' . $status . '): ' . mb_substr($errors ?: $output, 0, 500)];
    }
}
