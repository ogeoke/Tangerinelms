<?php

namespace Plugin\Marketplace\Client;

use Plugin\Marketplace\Library\LibraryService;
use Plugin\Marketplace\Support\Audit;
use Plugin\Marketplace\Support\Settings;

/**
 * From "I want this course" to a course in the catalogue, in one path for a free course of the library and a partner course:
 *
 *   free      request kept (requested) -> hidden course made (approved) -> package fetched, checked and put in the course (delivered) -> opened (live)
 *   partner   request kept (requested) -> hidden course made (approved) -> waits for its payment and package; when an administrator gives the package it goes
 *             on as above
 *
 * Every step that can fail is undone or kept in a state that can be tried again, with the reason on the order. Nothing is left half done, and the same
 * course is never added twice.
 */
final class Delivery
{
    private $client;
    private $orders;
    private $maker;
    private $importer;
    /** @var string|null for tests: the folder for the files that are being downloaded */
    public static $tempDir = null;

    public function __construct(?LibraryClient $client = null, ?OrderRepository $orders = null, ?CourseMaker $maker = null, ?PackageImporter $importer = null)
    {
        $this->client = $client ?: new LibraryClient();
        $this->orders = $orders ?: new OrderRepository();
        $this->maker = $maker ?: new CourseMaker();
        $this->importer = $importer ?: new PackageImporter();
    }

    private static function tempFile(): string
    {
        $dir = self::$tempDir ?? sys_get_temp_dir();

        return rtrim($dir, '/\\') . '/marketplace_' . bin2hex(random_bytes(8)) . '.zip';
    }

    private function result(bool $ok, string $message, ?int $orderId = null, ?string $status = null, ?int $courseId = null): array
    {
        return ['ok' => $ok, 'message' => $message, 'order_id' => $orderId, 'status' => $status, 'course_id' => $courseId];
    }

    // ---- a free course of the library -----------------------------------------------------------------

    public function addFree(int $libraryId, int $userId): array
    {
        $open = $this->orders->openFor('free', (string)$libraryId);
        if ($open !== null) {
            return $this->result(false, 'This course was already added to your LMS.', (int)$open['id'], $open['status'], $open['local_course_id'] !== null ? (int)$open['local_course_id'] : null);
        }
        $details = $this->client->course($libraryId);
        if (!$details['ok']) {
            return $this->result(false, (string)$details['error']);
        }
        $info = $details['data'];
        $orderId = $this->orders->insert('free', (string)$libraryId, (string)$info['title'], $userId, (int)$info['version']);
        if ($orderId <= 0) {
            return $this->result(false, 'The request could not be saved.');
        }

        return $this->run($orderId, $info, $userId, null);
    }

    /** Tries again an order that failed (the hidden course made before is used again). */
    public function retry(int $orderId, int $userId): array
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order['source'] !== 'free' || $order['status'] !== 'failed') {
            return $this->result(false, 'That request cannot be tried again.');
        }
        $details = $this->client->course((int)$order['remote_id']);
        if (!$details['ok']) {
            return $this->result(false, (string)$details['error'], $orderId, 'failed');
        }

        return $this->run($orderId, $details['data'], $userId, $order['local_course_id'] !== null ? (int)$order['local_course_id'] : null);
    }

    private function run(int $orderId, array $info, int $userId, ?int $courseId): array
    {
        $tmp = self::tempFile();
        try {
            if ($courseId === null) {
                $courseId = $this->maker->createPlaceholder($info);
                $this->orders->setCourse($orderId, $courseId);
            }
            $this->orders->setStatus($orderId, 'approved');
            if (!empty($info['has_image'])) {
                $got = $this->client->image((int)$info['id']);
                if ($got['ok']) {
                    $this->maker->setPicture($courseId, $got['data']['bytes'], $got['data']['type']);
                }
            }
            $r = $this->client->package((int)$info['id'], $tmp, (string)($info['package_sha256'] ?? ''));
            if (!$r['ok']) {
                throw new \RuntimeException((string)$r['error']);
            }
            if (($problem = LibraryService::packageProblem($tmp)) !== null) {
                throw new \RuntimeException('The package was refused: ' . $problem);
            }

            return $this->finish($orderId, $courseId, $tmp, $userId, (string)$info['title'], (int)($info['version'] ?? 1));
        } catch (\Throwable $e) {
            $message = $e instanceof \RuntimeException ? $e->getMessage() : 'Something went wrong while adding the course.';
            $this->orders->setStatus($orderId, 'failed', $message);
            Audit::record('Marketplace Free Course', 'A free course could not be added', 'marketplace.free_course_added', 'marketplace_order', (string)$orderId, ['Reason' => $message], 'failed');

            return $this->result(false, $message, $orderId, 'failed', $courseId);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** The package is in hand: it goes into the course, and the course is opened or kept closed as the site decided. */
    private function finish(int $orderId, int $courseId, string $zip, int $userId, string $title, int $version): array
    {
        $this->importer->import($zip, $courseId, $userId, $title);
        $this->orders->setVersion($orderId, $version);
        $this->orders->setStatus($orderId, 'delivered');
        $status = 'delivered';
        $message = 'The course was added. It is closed to learners until you open it (Courses list).';
        if (Settings::autoPublish() && $this->maker->setLive($courseId, true)) {
            $this->orders->setStatus($orderId, 'live');
            $status = 'live';
            $message = 'The course was added and is now in your course catalogue.';
        }
        $order = $this->orders->find($orderId);
        Audit::record('Marketplace Free Course', 'A course of the marketplace was added to the LMS', 'marketplace.free_course_added', 'marketplace_order', (string)$orderId, [
            'Source' => $order['source'] ?? '', 'Course' => $courseId, 'Status' => $status,
        ]);

        return $this->result(true, $message, $orderId, $status, $courseId);
    }

    // ---- a partner course -----------------------------------------------------------------------------

    /** The request is kept and the hidden course is made; it waits for its payment and package. */
    public function requestPartner(string $courseId, string $title, int $numUsers, float $price, int $userId, string $description = ''): array
    {
        $open = $this->orders->openFor('partner', $courseId);
        if ($open !== null) {
            return $this->result(false, 'This course was already requested.', (int)$open['id'], $open['status'], $open['local_course_id'] !== null ? (int)$open['local_course_id'] : null);
        }
        $orderId = $this->orders->insert('partner', $courseId, $title, $userId, null, max(1, $numUsers), $price);
        if ($orderId <= 0) {
            return $this->result(false, 'The request could not be saved.');
        }
        try {
            $local = $this->maker->createPlaceholder(['id' => 0, 'title' => $title, 'summary' => '', 'description' => $description, 'hours' => 0]);
            $this->orders->setCourse($orderId, $local);
            $this->orders->setStatus($orderId, 'approved');
        } catch (\Throwable $e) {
            $message = $e instanceof \RuntimeException ? $e->getMessage() : 'The course could not be prepared.';
            $this->orders->setStatus($orderId, 'failed', $message);

            return $this->result(false, $message, $orderId, 'failed');
        }

        return $this->result(true, 'Your request was sent. The course is prepared and will appear in your catalogue when it is paid and delivered.', $orderId, 'approved', $local);
    }

    /** The package of a partner course, given by an administrator: it goes into the prepared course, which then goes on as a free one. */
    public function attachPackage(int $orderId, string $zip, int $userId): array
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order['source'] !== 'partner' || $order['local_course_id'] === null || !in_array($order['status'], ['approved', 'failed'], true)) {
            return $this->result(false, 'This request cannot take a package now.');
        }
        if (($problem = LibraryService::packageProblem($zip)) !== null) {
            return $this->result(false, $problem, $orderId);
        }
        try {
            return $this->finish($orderId, (int)$order['local_course_id'], $zip, $userId, (string)$order['title'], 1);
        } catch (\Throwable $e) {
            $message = $e instanceof \RuntimeException ? $e->getMessage() : 'The package could not be added.';
            $this->orders->setStatus($orderId, 'failed', $message);
            Audit::record('Marketplace Partner Course', 'A partner course could not be delivered', 'marketplace.free_course_added', 'marketplace_order', (string)$orderId, ['Reason' => $message], 'failed');

            return $this->result(false, $message, $orderId, 'failed', (int)$order['local_course_id']);
        }
    }

    public function cancel(int $orderId): bool
    {
        $order = $this->orders->find($orderId);
        if ($order === null || in_array($order['status'], ['live', 'cancelled'], true)) {
            return false;
        }
        $ok = $this->orders->setStatus($orderId, 'cancelled');
        if ($ok) {
            Audit::record('Marketplace Order Cancelled', 'A request for a marketplace course was cancelled', 'marketplace.order_cancelled', 'marketplace_order', (string)$orderId, ['Source' => $order['source']]);
        }

        return $ok;
    }
}
