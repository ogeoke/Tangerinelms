<?php
// Makes a course draft with one AI picture (through the stand-in picture service) for a screenshot of the edit page. Prints the draft id.
require __DIR__ . '/harness.php';
use Plugin\KnowledgeAssistant\Core\Ai\EndpointGuard;
EndpointGuard::$resolver = null;
$GLOBALS['framework'] = ['knowledgeassistant_image_base_url' => 'http://127.0.0.1:18083/v1', 'knowledgeassistant_allow_private_endpoints' => 'on'];
wipe();
Seed::exec('DELETE FROM coursecreator_drafts');
$W = world('m', null);
set_tenant(null);
set_user($W['god'], ADMIN_GROUP_GODADMIN);
$content = ['title' => 'Workplace fire safety', 'description' => str_repeat('How to stay safe if there is a fire. ', 3), 'objectives' => ['Find the exits', 'Raise the alarm', 'Help others'], 'material' => '', 'modules' => [['title' => 'Getting out', 'lessons' => [
    ['title' => 'Evacuation', 'summary' => 'How to leave the building safely.', 'body' => "## Leave calmly\nWalk to the nearest exit and go to the assembly point."],
    ['title' => 'Alarms', 'summary' => 'What the alarm sounds like.', 'body' => '']]]]];
$id = (new Plugin\CourseCreator\Draft\DraftRepository())->save(0, 'course', $W['god'], $content, ['pasted' => false, 'lessons' => []]);
(new Plugin\CourseCreator\Service\CourseCreatorService())->makeImage($W['god'], $id, 0, 0, 'People walking calmly to a green exit door', '');
echo $id . ' ' . $W['god'] . "\n";
