<?php


/*
 * AI Chatbot
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\aichatbot;


use AichatbotAiService;

defined('IN_FORMA') or exit('Direct access is forbidden.');

require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';
require_once _plugins_ . '/aichatbot/Features/lib/AichatbotDocumentProcessor.php';

class Plugin extends \FormaPlugin
{
    public static function install()
    {

        $acl_manager = \FormaLms\lib\Forma::getAclManager();

        $config = AichatbotAiService::getConfig();

        $apiKey = $config['api_key'];
        $endpoint = $config['endpoint'];
        $model = $config['model'];

        parent::addSetting('aichatbot_api_key', 'string', 255, $apiKey);
        parent::addSetting('aichatbot_api_endpoint', 'string', 255, $endpoint);
        parent::addSetting('aichatbot_model', 'string', 255, $model);

        $permission_admin = [$acl_manager->getGroupST(ADMIN_GROUP_ADMIN)];
        $permission_godadmin = [$acl_manager->getGroupST(ADMIN_GROUP_GODADMIN)];
        $permission_admins = array_merge($permission_admin, $permission_godadmin);

        $menu = [
            'name' => '_AI_CHATBOT',
            'idParent' => 'NULL',
            'ofPlatform' => 'alms',
            'image' => '<i class="fa fa-robot fa-fw"></i>'
        ];
        $menu_under = [
            'moduleName' => 'aichatbot',
            'defaultName' => '_AI_CHATBOT',
            'associatedToken' => 'view',
            'mvcPath' => 'alms/aichatbot/show',
            'ofPlatform' => 'alms'
        ];

        self::addMenu($menu, $menu_under, $permission_admins);

    }

    public static function uninstall()
    {

    }

    public static function activate()
    {
        ini_set('display_errors', 1);
        ini_set('display_startup_errors', 1);
        error_reporting(E_ALL);
        parent::addRequest("lms", "aichatbot", "AichatbotLmsController", "AichatbotLms");
        parent::addRequest("alms", "aichatbot", "AichatbotAlmsController", "AichatbotAlms");

        self::seedSystemCapabilities();
        self::seedDefaultFaqs();
    }

    public static function deactivate()
    {

    }

    private static function seedSystemCapabilities()
    {
        require_once _plugins_ . '/aichatbot/Features/lib/AichatbotAiService.php';
        // 1️⃣ Check if already seeded
        $exists = sql_fetch_row(sql_query("
            SELECT id 
            FROM ai_documents 
            WHERE title = 'System AI Capabilities'
            LIMIT 1
        "));

        if ($exists) {
            return;
        }

        // 2️⃣ Insert system document
        sql_query("
            INSERT INTO ai_documents (title, type, status)
            VALUES ('System AI Capabilities', 'system', 'indexed')
        ");

        $documentId = sql_insert_id();

        // 3️⃣ Default capabilities content
        $content = "
        This AI is a Knowledge Repository Assistant embedded within the LMS.
    
        It can:
        - Answer questions strictly from approved internal documents.
        - Explain policies, procedures, and compliance rules.
        - Summarize SOPs and manuals.
        - Provide structured bullet summaries.
        - Display document sources clearly.
        - Maintain short-term conversation context.
        - Allow follow-up questions.
        - Escalate unresolved questions to a subject matter expert.
        - Log queries for reporting and analytics.
    
        It does NOT:
        - Access the public internet.
        - Generate responses outside approved knowledge sources.
        - Provide personal opinions.
        - Modify system records.
        - Access private user data beyond this session.
    
        This AI is designed for governance, compliance, and internal knowledge access.
        ";

        $content = strip_tags($content);
        $content = preg_replace('/\s+/', ' ', $content);

        // 4️⃣ Chunk
        $chunks = self::chunkText($content, 800);

        foreach ($chunks as $index => $chunk) {

            $embedding = \AichatbotAiService::generateEmbedding($chunk);

            if (!$embedding) {
                continue;
            }

            $metadata = [
                'title' => 'System AI Capabilities',
                'section' => 'Section ' . ($index + 1),
                'chunk_index' => $index,
                'file_type' => 'system',
                'is_system' => 1,
                'created_at' => date('Y-m-d H:i:s')
            ];

            sql_query("
            INSERT INTO ai_chunks (source_type, source_id, content, embedding, metadata)
                VALUES (
                'document',
                    $documentId,
                    '" . sanitizeData($chunk) . "',
                    '" . sanitizeData(json_encode($embedding)) . "',
                    '" . sanitizeData(json_encode($metadata)) . "'
                )
            ");
        }
    }

    private static function chunkText(string $text, int $chunkSize = 800): array
    {
        $chunks = [];

        while (strlen($text) > $chunkSize) {

            $chunk = substr($text, 0, $chunkSize);

            $lastPeriod = strrpos($chunk, '.');
            if ($lastPeriod !== false && $lastPeriod > 400) {
                $chunk = substr($chunk, 0, $lastPeriod + 1);
            }

            $chunks[] = trim($chunk);

            $text = substr($text, strlen($chunk));
        }

        if (!empty(trim($text))) {
            $chunks[] = trim($text);
        }

        return $chunks;
    }

    private static function seedDefaultFaqs(): void
    {
        // Check if already seeded
        $exists = sql_fetch_row(sql_query("SELECT COUNT(*) FROM ai_faqs"));
        if ((int)$exists[0] > 0) {
            return;
        }

        $faqs = self::getDefaultFaqData();

        foreach ($faqs as $faq) {

            $question = sanitizeData($faq['question']);
            $answer = sanitizeData($faq['answer']);

            sql_query("
            INSERT INTO ai_faqs (question,answer,status,index_status)
            VALUES ('$question','$answer','published','processing')
            ");

            $faqId = sql_insert_id();

            try {

                $content = $faq['question'] . "\n\n" . $faq['answer'];

                $embedding = \AichatbotAiService::generateEmbedding($content);

                if (!$embedding) {
                    throw new \Exception('Embedding failed');
                }

                $metadata = [
                    'title' => 'FAQ',
                    'section' => $faq['question'],
                    'type' => 'faq',
                    'created_at' => date('Y-m-d H:i:s')
                ];

                sql_query("
                    INSERT INTO ai_chunks (source_type,source_id,content,embedding,metadata)
                    VALUES (
                        'faq',
                        $faqId,
                        '" . sanitizeData($content) . "',
                        '" . sanitizeData(json_encode($embedding)) . "',
                        '" . sanitizeData(json_encode($metadata)) . "'
                    )
                ");

                sql_query("UPDATE ai_faqs SET index_status = 'indexed' WHERE id = $faqId");

            } catch (\Exception $e) {
                sql_query("UPDATE ai_faqs SET index_status = 'failed' WHERE id = $faqId");
            }
        }
    }

    private static function getDefaultFaqData(): array
    {
        return [

            /* ===============================
               1. GENERAL PLATFORM QUESTIONS
            =============================== */

            [
                'question' => 'What is Tangerine365 LMS?',
                'answer' => 'Tangerine365 LMS is a cloud-based Learning Management System designed to help organizations manage training, competencies, certifications, assessments, and performance development in a centralized digital environment.'
            ],

            [
                'question' => 'Who can use Tangerine365 LMS?',
                'answer' => 'The platform is suitable for corporates, financial institutions, educational institutions, government agencies, training providers, and SMEs. It supports administrators, instructors, supervisors, and learners.'
            ],

            [
                'question' => 'Is Tangerine365 cloud-based or on-premise?',
                'answer' => 'Tangerine365 is primarily cloud-hosted but can be deployed on-premise depending on client requirements and licensing agreements.'
            ],

            [
                'question' => 'Can the LMS support multiple departments or business units?',
                'answer' => 'Yes. The platform supports multi-department structure, role-based access control, branch/location-based segmentation, and group-based user assignment.'
            ],

            [
                'question' => 'Does Tangerine365 support mobile access?',
                'answer' => 'Yes. The platform is responsive and accessible via desktop, tablet, and mobile browsers and can support mobile app integration.'
            ],

            /* ===============================
               2. USER MANAGEMENT
            =============================== */

            [
                'question' => 'How do I create a new user?',
                'answer' => 'Log in as Admin → Navigate to User Management → Click Add New User → Fill in user details → Assign role and permissions → Click Save.'
            ],

            [
                'question' => 'Can I bulk upload users?',
                'answer' => 'Yes. Download the template, populate Excel/CSV, upload via Bulk Upload, validate and confirm import.'
            ],

            [
                'question' => 'How do I assign roles to users?',
                'answer' => 'User Profile → Edit → Role Assignment → Select role → Save. Roles include Super Admin, Admin, Instructor, Supervisor, and Learner.'
            ],

            [
                'question' => 'Can I deactivate a user instead of deleting them?',
                'answer' => 'Yes. Deactivation preserves training history, certifications, and audit records.'
            ],

            [
                'question' => 'Can users belong to multiple groups or departments?',
                'answer' => 'Yes. The LMS supports multi-group assignment for flexible reporting and targeting.'
            ],

            /* ===============================
               3. COURSE & CONTENT
            =============================== */

            [
                'question' => 'How do I create a new course?',
                'answer' => 'Course Management → Create Course → Enter details → Upload materials → Set completion criteria → Publish.'
            ],

            [
                'question' => 'What content formats are supported?',
                'answer' => 'SCORM 1.2 / 2004, MP4 videos, PDFs, PowerPoint, external links, HTML content, and assessments.'
            ],

            [
                'question' => 'How do I upload a SCORM package?',
                'answer' => 'Course → Add Content → Upload SCORM → Upload zipped file → Configure tracking → Save & Publish.'
            ],

            [
                'question' => 'How do I assign a course to users?',
                'answer' => 'Course → Assign → Select Users/Groups → Set deadline → Save.'
            ],

            [
                'question' => 'Can I set course expiration dates?',
                'answer' => 'Yes. You can set enrollment deadline, completion deadline, and certification validity period.'
            ],

            [
                'question' => 'Can courses be mandatory?',
                'answer' => 'Yes. Mark the course as Mandatory during configuration.'
            ],

            /* ===============================
               4. COMPETENCY
            =============================== */

            [
                'question' => 'What is a competency in Tangerine365?',
                'answer' => 'A competency represents a measurable skill, knowledge area, or capability required for a specific role.'
            ],

            [
                'question' => 'How do I create a competency?',
                'answer' => 'Competency Management → Create Competency → Define name, description, proficiency levels → Save.'
            ],

            [
                'question' => 'How do I assign a competency to users?',
                'answer' => 'Competency → Assign → Select Users/Groups → Save.'
            ],

            [
                'question' => 'Can competencies be linked to courses?',
                'answer' => 'Yes. Courses can be mapped to competencies and automatically update status upon completion.'
            ],

            [
                'question' => 'How do I track competency progress?',
                'answer' => 'Reports → Competency Report → Filter by User/Department/Role.'
            ],

            [
                'question' => 'Can I set proficiency levels?',
                'answer' => 'Yes. Example levels include Beginner, Intermediate, Advanced, and Expert.'
            ],

            /* ===============================
               5. ASSESSMENTS
            =============================== */

            [
                'question' => 'How do I create an assessment?',
                'answer' => 'Assessment Management → Create Assessment → Add questions → Set passing score → Attach to course.'
            ],

            [
                'question' => 'Can I randomize questions?',
                'answer' => 'Yes. Question banks can be randomized for each attempt.'
            ],

            [
                'question' => 'How do I set a passing score?',
                'answer' => 'Set minimum percentage required during assessment configuration.'
            ],

            [
                'question' => 'Can learners retake an assessment?',
                'answer' => 'Yes. Admin can configure number of attempts, retake delay, and scoring rules.'
            ],

            [
                'question' => 'How are certificates generated?',
                'answer' => 'Certificates can be automatically generated upon completion, manually issued, and configured with expiration.'
            ],

            [
                'question' => 'Can certificates expire?',
                'answer' => 'Yes. Admin can define validity period and enable renewal reminders.'
            ],

            /* ===============================
               6. REPORTING
            =============================== */

            [
                'question' => 'What reports are available?',
                'answer' => 'Course completion, user activity, assessment results, competency report, certification report, departmental performance.'
            ],

            [
                'question' => 'Can I export reports?',
                'answer' => 'Yes. Reports can be exported in Excel, CSV, or PDF.'
            ],

            [
                'question' => 'Can supervisors view team progress?',
                'answer' => 'Yes. Supervisors can access team dashboard, completion status, competency gaps, and alerts.'
            ],

            [
                'question' => 'Is there a dashboard overview?',
                'answer' => 'Yes. Dashboard shows active users, completion rate, overdue trainings, and certification alerts.'
            ],

            /* ===============================
               7. NOTIFICATIONS
            =============================== */

            [
                'question' => 'Can the system send automatic email reminders?',
                'answer' => 'Yes. For course assignment, deadlines, assessment results, certificate expiry, and activation.'
            ],

            [
                'question' => 'Can notifications be customized?',
                'answer' => 'Yes. Admin can configure templates, branding, and triggers.'
            ],

            /* ===============================
               8. SYSTEM ADMIN
            =============================== */

            [
                'question' => 'Can the LMS be white-labeled?',
                'answer' => 'Yes. Clients can customize logo, brand colors, domain URL, and email templates.'
            ],

            [
                'question' => 'How is user access controlled?',
                'answer' => 'Through Role-Based Access Control (RBAC) including Admin, Instructor, Supervisor, and Learner.'
            ],

            [
                'question' => 'Can the LMS integrate with other systems?',
                'answer' => 'Yes. Possible integrations include HR systems, payroll, SSO, APIs, and payment gateways.'
            ],

            [
                'question' => 'Is data secure?',
                'answer' => 'Yes. Includes HTTPS encryption, role permissions, audit logs, and secure hosting.'
            ],

            [
                'question' => 'Does the system maintain audit logs?',
                'answer' => 'Yes. Major actions are logged for compliance and traceability.'
            ],

            /* ===============================
               9. SUBSCRIPTION
            =============================== */

            [
                'question' => 'Can clients manage their own subscriptions?',
                'answer' => 'Yes, if enabled. Clients can upgrade plans, renew subscriptions, and view invoices.'
            ],

            [
                'question' => 'What happens when subscription expires?',
                'answer' => 'Account may be suspended. Access restricted. Data retained for defined period.'
            ],

            /* ===============================
               10. TECHNICAL SUPPORT
            =============================== */

            [
                'question' => 'What should I do if I forget my password?',
                'answer' => 'Click Forgot Password → Enter email → Follow reset instructions.'
            ],

            [
                'question' => 'Why can’t a learner access a course?',
                'answer' => 'Check course assignment, enrollment status, completion deadline, user role, and subscription status.'
            ],

            [
                'question' => 'What browsers are supported?',
                'answer' => 'Latest versions of Chrome, Edge, Firefox, and Safari.'
            ],

            [
                'question' => 'How do I contact support?',
                'answer' => 'Contact Tangerine365 Support via email, support portal, or assigned account manager.'
            ],

            /* ===============================
               11. ENTERPRISE
            =============================== */

            [
                'question' => 'Can we structure training by job roles?',
                'answer' => 'Yes. Create job profiles, map competencies to roles, and auto-assign required courses.'
            ],

            [
                'question' => 'Can we track regulatory compliance training?',
                'answer' => 'Yes. Supports mandatory tracking, expiry monitoring, compliance reporting, and audit exports.'
            ],

            [
                'question' => 'Can we restrict content by location or branch?',
                'answer' => 'Yes. Courses can be targeted by department, branch, region, role, or custom groups.'
            ],

            [
                'question' => 'Can we migrate data from an existing LMS?',
                'answer' => 'Yes. Migration can include users, courses, completion history, and certificates subject to technical review.'
            ],

            /* ===============================
               12. TROUBLESHOOTING
            =============================== */

            [
                'question' => 'User not receiving email',
                'answer' => 'Possible cause: spam filter. Resolution: check spam folder and verify email.'
            ],

            [
                'question' => 'Course not launching',
                'answer' => 'Possible cause: SCORM issue. Resolution: re-upload package.'
            ],

            [
                'question' => 'Report missing data',
                'answer' => 'Possible cause: filter applied. Resolution: reset filters.'
            ],

            [
                'question' => 'Certificate not generated',
                'answer' => 'Possible cause: completion rule not met. Resolution: verify passing score.'
            ],
        ];
    }
}
