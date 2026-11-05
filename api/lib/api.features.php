<?php
declare(strict_types=1);

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';

class Features_API extends API
{
    public function __construct()
    {
        parent::__construct();
        // Set to false if you don't want to require authentication
         $this->needAuthentication = false;
    }

    /**
     * Get list of LMS features and properties
     *
     * @return array
     */
    public function index(): array
    {
        try {
            $features = $this->getFeatures();
            $properties = $this->getProperties();

            http_response_code(200);
            return [
                'success' => true,
                'features' => $features,
                'properties' => $properties
            ];
        } catch (\Exception $e) {
            http_response_code(500);
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get available LMS features
     *
     * @return array
     */
    private function getFeatures(): array
    {
        return [
            ['key' => 'course-management', 'name' => 'Course Management'],
            ['key' => 'scorm-management', 'name' => 'SCORM Content Management'],
            ['key' => 'assessment-engine', 'name' => 'Assessment & Testing Engine'],
            ['key' => 'proctoring', 'name' => 'Online Exam Proctoring'],
            ['key' => 'reporting-analytics', 'name' => 'Reporting & Analytics'],
            ['key' => 'certificate-builder', 'name' => 'Certificate Builder'],
            ['key' => 'user-management', 'name' => 'User & Role Management'],
            ['key' => 'notifications-messaging', 'name' => 'Notifications & Messaging System'],
            ['key' => 'support-desk', 'name' => 'Integrated Support Desk'],
        ];
    }

    /**
     * Get LMS properties/limits
     *
     * @return array
     */
    private function getProperties(): array
    {
        return [
            [
                'key' => 'max-users',
                'name' => 'Maximum Number of Users',
                'type' => 'number',
                'defaultValues' => ['1000']
            ],
            [
                'key' => 'max-courses',
                'name' => 'Maximum Number of Courses',
                'type' => 'number',
                'defaultValues' => ['500']
            ],
            [
                'key' => 'max-scorm-size',
                'name' => 'Maximum SCORM Package Size (GB)',
                'type' => 'number',
                'defaultValues' => ['2']
            ],
            [
                'key' => 'max-concurrent-course',
                'name' => 'Maximum Concurrent Course',
                'type' => 'number',
                'defaultValues' => ['1']
            ],
            [
                'key' => 'session-timeout',
                'name' => 'User Session Timeout (minutes)',
                'type' => 'number',
                'defaultValues' => ['60']
            ],
            [
                'key' => 'two-factor-enabled',
                'name' => 'Two Factor Authentication Enabled',
                'type' => 'boolean',
                'defaultValues' => ['false']
            ]
        ];
    }
}

