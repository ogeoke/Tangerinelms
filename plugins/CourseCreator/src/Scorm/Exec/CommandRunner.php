<?php

namespace Plugin\CourseCreator\Scorm\Exec;

/**
 * Runs an outside program (ffmpeg, pdftoppm) with a time limit. The command is a list of separate arguments and is never
 * given to a shell, so a file name cannot add anything to it. The output goes to a temporary file, which also works on Windows.
 */
class CommandRunner
{
    private $found = [];

    /**
     * @param string[] $command program first, then its arguments
     *
     * @return array exit code (-1 when it could not be started or was stopped for taking too long), last part of what it printed
     */
    public function run(array $command, int $timeoutSeconds): array
    {
        if (!function_exists('proc_open') || !$command) {
            return [-1, 'Programs cannot be run on this server.'];
        }
        $log = tempnam(sys_get_temp_dir(), 'scc');
        if ($log === false) {
            return [-1, 'No temporary file.'];
        }
        $process = @proc_open(array_map('strval', $command), [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes);
        if (!is_resource($process)) {
            @unlink($log);

            return [-1, 'The program could not be started.'];
        }
        fclose($pipes[0]);
        $deadline = time() + max(1, $timeoutSeconds);
        $code = -1;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $code = (int)$status['exitcode'];
                break;
            }
            if (time() > $deadline) {
                proc_terminate($process, 9);
                $code = -1;
                file_put_contents($log, "\nStopped: it took longer than {$timeoutSeconds} seconds.", FILE_APPEND);
                break;
            }
            usleep(100000);
        }
        proc_close($process);
        $output = (string)@file_get_contents($log);
        @unlink($log);

        return [$code, substr($output, -2000)];
    }

    /** True when the program starts and answers a version request. Remembered for the rest of the request. */
    public function exists(string $program, string $versionFlag = '-version'): bool
    {
        if (!isset($this->found[$program])) {
            [$code] = $this->run([$program, $versionFlag], 15);
            $this->found[$program] = $code === 0;
        }

        return $this->found[$program];
    }
}
