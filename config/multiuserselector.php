<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

return [
    'processors' => [
        'communication' => [
            'includes' => _lms_ . '/admin/models/CommunicationAlms.php',
            'className' => 'CommunicationAlms',
            'returnType' => 'redirect'
        ],
        'adminmanager' => [
            'includes' => _adm_.'/models/AdminmanagerAdm.php',
            'className' => 'AdminmanagerAdm',
            'returnType' => 'redirect'
        ],
        'lmsmenu' => [
            'includes' => _lms_ . '/admin/models/LmsMenuAlms.php',
            'className' => 'LmsMenuAlms',
            'returnType' => 'redirect'
        ],
        'coursesubscription' => [
            'includes' => 'Tangerine365\lib\Services\Courses\\' ,
            'className' => 'CourseSubscriptionService',
            'returnType' => 'render',
            'returnView' => 'level',
            'subFolderView' => 'subscription',
            'additionalPaths' => [_lms_.'/admin/views'],
            'useNamespace' =>  true
        ],
        'multiplecoursesubscription' => [
            'includes' => 'Tangerine365\lib\Services\Courses\\' ,
            'className' => 'CourseSubscriptionService',
            'returnType' => 'render',
            'returnView' => 'multiple_subscription_2',
            'subFolderView' => 'subscription',
            'additionalPaths' => [_lms_.'/admin/views'],
            'useNamespace' =>  true
        ],
        'lmstab' => [
            'includes' => _lms_ . '/lib/lib.middlearea.php',
            'className' => 'Man_MiddleArea',
            'returnType' => 'redirect'
        ],
        'lmsblock' => [
            'includes' => _lms_ . '/lib/lib.middlearea.php',
            'className' => 'Man_MiddleArea',
            'returnType' => 'redirect'
        ],
        'dashboardsetting' => [
            'includes' => _adm_.'/models/DashboardsettingsAdm.php',
            'className' => 'DashboardsettingsAdm',
            'returnType' => 'redirect'
        ],
        'rule' => [
            'includes' => _lms_ . '/admin/models/EnrollrulesAlms.php',
            'className' => 'EnrollRulesAlms',
            'returnType' => 'redirect'
        ],
        'aggregatedcertificate' => [
            'includes' => _lms_ . '/lib/lib.aggregated_certificate.php',
            'className' => 'AggregatedCertificate',
            'returnType' => 'render',
            'returnView' => 'associationCreate',
            'subFolderView' => 'aggregatedcertificate',
            'additionalPaths' => [_lms_.'/admin/views']
        ],
        'competence' => [
            'includes' => _adm_.'/models/CompetencesAdm.php',
            'className' => 'CompetencesAdm',
            'returnType' => 'render',
            'returnView' => 'users_assign',
            'subFolderView' => 'competences',
            'additionalPaths' => [_adm_.'/views']
        ],
        'role' => [
            'includes' => _adm_.'/models/FunctionalrolesAdm.php',
            'className' => 'FunctionalrolesAdm',
            'returnType' => 'redirect'
            ],
        'group' => [
            'includes' => _adm_.'/models/GroupmanagementAdm.php',
            'className' => 'GroupmanagementAdm',
            'returnType' => 'redirect'
            ],
        'coursepath' => [
            'includes' => _lms_ . '/admin/models/SubscriptionAlms.php',
            'className' => 'SubscriptionAlms',
            'returnType' => 'redirect'
            ],
        'organization' => [
            'includes' => _lms_ . '/modules/organization/orglib.php',
            'className' => 'OrgDirDb',
            'returnType' => 'redirect'
            ],
        'newsletter' => [
            'includes' => 'Tangerine365\lib\Services\Newsletters\\' ,
            'className' => 'NewsletterService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
        ],
        'reportuser' => [
            'includes' => 'Tangerine365\lib\Services\Reports\\' ,
            'className' => 'ReportService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
        ],
        'reportschedule' => [
            'includes' => 'Tangerine365\lib\Services\Reports\\' ,
            'className' => 'ReportScheduleService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
        ],
        'newslettercourse' => [
            'includes' => 'Tangerine365\lib\Services\Newsletters\\' ,
            'className' => 'NewsletterService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
        ],
        'advicecourse' => [
            'includes' => 'Tangerine365\lib\Services\Advices\\' ,
            'className' => 'AdviceService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
        ],
        'message' => [
            'includes' => _adm_.'/lib/lib.message.php' ,
            'className' => 'MessageModule',
            'returnType' => 'redirect',
        ],
        'orgnode' => [
            'includes' => _adm_.'/models/UsermanagementAdm.php',
            'className' => 'UsermanagementAdm',
            'returnType' => 'redirect'
            ],
        'learninggroup' => [
            'includes' => 'Tangerine365\lib\Services\Courses\\',
            'className' => 'LearningGroupService',
            'returnType' => 'redirect',
            'useNamespace' =>  true
            ],
        'jitsimeet' => [
            'includes' => _plugins_ . '/Jitsimeet/Features/appLms/models/JitsimeetLms.php',
            'className' => 'JitsimeetLms',
            'returnType' => 'redirect'
            ],
        'tigapoll' => [
            'includes' => _plugins_ . '/Tiga/Features/lib/lib.tiga.php',
            'className' => 'TigaPollModule',
            'returnType' => 'redirect'
            ],
        'tigaquiz' => [
            'includes' => _plugins_ . '/Tiga/Features/lib/lib.tiga.php',
            'className' => 'TigaQuizModule',
            'returnType' => 'redirect'
            ],
        'managerteam' => [
            'includes' => _plugins_ . '/ManagerTools/src/Team/ManagerTeamAccessModel.php',
            'className' => 'ManagerTeamAccessModel',
            'returnType' => 'redirect'
            ],
        'ebookassign' => [
            'includes' => _plugins_ . '/Ebooks/src/Service/EbookAssignAccessModel.php',
            'className' => 'EbookAssignAccessModel',
            'returnType' => 'redirect'
            ],
    ],
    "use_filter" => [
        "organization" => "course",
        "learninggroup" => "course",
        "newslettercourse" => "course",
        "advicecourse" => "course",
        "message" => "message"
        ],

];