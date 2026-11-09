<?php

namespace Plugin\CourseCreator\Scorm\Convert;

use Plugin\CourseCreator\Scorm\Exec\CommandRunner;

/**
 * Turns the video and audio formats that browsers do not play (mov, avi, mkv, wmv, wma ...) into MP4 (H.264 and AAC) or MP3,
 * with ffmpeg, when ffmpeg is installed on the server. Files browsers already play are not touched.
 */
class MediaTranscoder
{
    /** the longest the conversion of one file may run */
    public const TIMEOUT = 1800;

    private $runner;
    private $program;

    public function __construct(CommandRunner $runner, string $program = 'ffmpeg')
    {
        $this->runner = $runner;
        $this->program = $program;
    }

    public function available(): bool
    {
        return $this->runner->exists($this->program);
    }

    /**
     * @return string path of the converted file, inside $outputDir
     *
     * @throws \RuntimeException with a message fit to show the author
     */
    public function convert(string $input, string $outputDir, string $kind, string $baseName): string
    {
        if (!$this->available()) {
            throw new \RuntimeException('This file type needs the program ffmpeg to be converted, and it is not installed on the server. Convert the file to MP4 (video) or MP3 (audio) first, or ask your administrator to install ffmpeg.');
        }
        $isVideo = $kind === 'video';
        $output = rtrim($outputDir, '/\\') . DIRECTORY_SEPARATOR . $baseName . ($isVideo ? '.mp4' : '.mp3');
        [$code, $log] = $this->runner->run($this->arguments($input, $output, $isVideo), self::TIMEOUT);
        if ($code !== 0 || !is_file($output) || filesize($output) === 0) {
            @unlink($output);

            throw new \RuntimeException('The file could not be converted' . (stripos($log, 'Stopped:') !== false ? ' because it took too long.' : '. It may be damaged or use a format ffmpeg cannot read.'));
        }

        return $output;
    }

    /** @return string[] the command: no shell is used, so nothing in a file name can change it */
    public function arguments(string $input, string $output, bool $isVideo): array
    {
        if ($isVideo) {
            return [$this->program, '-nostdin', '-y', '-i', $input, '-map', '0:v:0', '-map', '0:a:0?', '-vf', "scale='min(1280,iw)':-2", '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '26',
                '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-sn', '-dn', $output];
        }

        return [$this->program, '-nostdin', '-y', '-i', $input, '-vn', '-map', '0:a:0', '-c:a', 'libmp3lame', '-q:a', '4', $output];
    }
}
