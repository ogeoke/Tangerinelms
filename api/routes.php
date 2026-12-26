<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/*
 * Clean API routes: [HTTP verb, path after /api/, API module, module method].
 * {name} in a path is passed to the method as $params['name'].
 * A path that is not listed here goes on to the /api/<module>/<method> handling, so do not start a route with the name of an existing module.
 */
return [
    ['GET', 'health', 'integration', 'health'],
    ['POST', 'ecms/webhook', 'integration', 'ecmsWebhook'],
    ['GET', 'courses', 'integration', 'courses'],
    ['GET', 'courses/categories', 'integration', 'courseCategories'],
    ['GET', 'courses/enrolments', 'integration', 'staffEnrolments'],
    ['GET', 'courses/my-enrolments', 'integration', 'myEnrolments'],
    ['GET', 'courses/enrolments/{email}', 'integration', 'userEnrolments'],
    ['POST', 'courses/{course_id}/assignments', 'integration', 'assignCourse'],
];
