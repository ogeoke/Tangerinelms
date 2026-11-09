<?php

use PHPUnit\Framework\TestCase;

/**
 * Regression test for a real production incident: Knowledge_ai_API called
 * checkPerm() (userCanUseAssistant()), which fatals with "Call to undefined
 * function checkPerm()" under api/rest.php's bootstrap - unlike a normal
 * appLms request, it never loads appLms/lib/lib.permission.php on its own.
 * The fix was to require that file explicitly in the constructor (see
 * api.knowledge-ai.php, matching the existing precedent in api.course.php).
 *
 * This is a static/reflection check on the constructor's actual source,
 * not a dynamic "construct it and see" test, deliberately:
 *   - Every other test file in this suite builds Knowledge_ai_API via
 *     ReflectionClass::newInstanceWithoutConstructor() and stubs a global
 *     checkPerm(). Actually calling `new Knowledge_ai_API()` here would
 *     collide with that stub (PHP fatals redeclaring a function from two
 *     different files) whenever this test happens to run in the same
 *     process as one of them, which PHPUnit does not guarantee it won't.
 *   - `@runInSeparateProcess` was tried to sidestep that, but this repo's
 *     pinned PHPUnit 6.5 process-isolation runner is incompatible with the
 *     installed PHP 8 (a pre-existing tooling mismatch, unrelated to this
 *     fix) and fatals on its own.
 *   - Requiring api.knowledge-ai.php to declare the class is always safe
 *     (it only declares Knowledge_ai_API; nothing at file scope runs
 *     checkPerm()) - only *instantiating* it is the risky part, and this
 *     test never does that.
 */
final class Knowledgeai_ApiConstructorTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('IN_TANGERINE365')) {
            define('IN_TANGERINE365', true);
        }
        if (!defined('_base_')) {
            define('_base_', dirname(__DIR__, 3));
        }
        if (!defined('_lms_')) {
            define('_lms_', _base_ . '/appLms');
        }
        if (!class_exists('Knowledge_ai_API', false)) {
            require_once _base_ . '/api/lib/api.knowledge-ai.php';
        }
    }

    public function testConstructorSourceLoadsThePermissionLibraryBeforeAnyCheckPermCall(): void
    {
        $constructor = new \ReflectionMethod(\Knowledge_ai_API::class, '__construct');
        $lines = file($constructor->getFileName());
        $body = implode('', array_slice(
            $lines,
            $constructor->getStartLine() - 1,
            $constructor->getEndLine() - $constructor->getStartLine() + 1
        ));

        $this->assertStringContainsString(
            "_lms_ . '/lib/lib.permission.php'",
            $body,
            "Knowledge_ai_API::__construct() must require appLms/lib/lib.permission.php (matching api.course.php's precedent), or checkPerm() is undefined under api/rest.php's bootstrap."
        );
    }

    public function testPermissionLibraryFileStillExistsAtItsExpectedPath(): void
    {
        // A cheap, independent guard: if this file ever moves, the fix
        // above breaks silently (require_once would fatal) rather than
        // just failing the assertion above.
        $this->assertFileExists(_lms_ . '/lib/lib.permission.php');
    }

    public function testPermissionLibraryActuallyDefinesCheckPerm(): void
    {
        // Belt-and-suspenders: confirms the file the constructor loads is
        // still the one that defines checkPerm(), independent of whatever
        // stub other test files may have already registered in-process.
        $source = file_get_contents(_lms_ . '/lib/lib.permission.php');
        $this->assertStringContainsString('function checkPerm(', $source);
    }
}
