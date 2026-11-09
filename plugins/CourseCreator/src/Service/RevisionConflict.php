<?php

namespace Plugin\CourseCreator\Service;

/** A save of the lesson editor was refused because the draft was saved from another window since the editor last saw it. */
final class RevisionConflict extends \RuntimeException
{
}
