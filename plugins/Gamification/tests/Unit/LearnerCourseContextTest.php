<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Gamification learner pages leave an open course (like core's &sop=unregistercourse links); the POST notifications poll must not. */
final class LearnerCourseContextTest extends TestCase
{
    public function testPageViewsCloseTheCourseButPostsDoNot(): void
    {
        $src = (string)file_get_contents(dirname(__DIR__, 2) . '/Features/appLms/controllers/GamificationLmsController.php');
        $this->assertMatchesRegularExpression('/function init\(\).*?\$this->leaveCourse\(\);/s', $src);
        $this->assertMatchesRegularExpression("/function leaveCourse\(\).*?REQUEST_METHOD.*?!== 'GET'\) \{\s*return;.*?remove\('idCourse'\)/s", $src);
    }
}
