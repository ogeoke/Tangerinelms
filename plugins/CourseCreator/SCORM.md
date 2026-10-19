# SCORM converter (part of the Course Creator)

(Until version 2.1 this was a plugin of its own, **SCORM Converter**. It is now part of the Course Creator: one plugin. Code in `src/Scorm/`, screens in `Features/appLms/admin/views/scormconverter/`, tests in `tests/scorm/`.)

Turns the files an author already has into a **SCORM package** that tells the LMS when the learner has completed it.

It uses no AI. Where: in a course's content (Learning object management), **Create new > SCORM from files**. The administrator chooses up to 20 files and gets one zip, which they can **add to the course straight away** (the course they came from is offered first) or download and upload by hand as a SCORM learning object. Screens use the LMS look and the Language management like the rest of the Course Creator; the permission is the Course Creator's.

| File | Becomes | Completed by |
| --- | --- | --- |
| Video: mp4, m4v, webm, ogv | A video player | Playing at least the set share of it (default 90%). Only continuous playing counts: skipping ahead earns nothing, and the place is remembered |
| Video: mov, avi, mkv, wmv, flv, 3gp, mpg | The same, **converted to MP4 (H.264 and AAC) with ffmpeg** | The same |
| Audio: mp3, m4a, ogg, wav, aac (wma, amr with ffmpeg) | An audio player | The same |
| PDF | **Page pictures** with `pdftoppm` (poppler) when it is installed: works on phones and in apps, and shows which pages were seen. Otherwise the PDF is **embedded** | Going through every page; or, embedded, clicking "I have finished reading" after a wait (default 20 seconds) |
| Word (docx) | A web page: headings, bold, italic, underline, bulleted and numbered lists (nested), tables, pictures | Scrolling to the end (a short document: after a few seconds) |
| PowerPoint (pptx) | Slides: title, text with bullets, tables, pictures | Going through every slide |
| Picture: png, jpg, gif, webp | A page with the picture | Opening it |
| Text (txt) | A web page | Scrolling to the end |

Each file is one lesson (SCO) of the package, in the order chosen. The author can name the package and each lesson, and pick **SCORM 1.2** (works almost everywhere) or **SCORM 2004 4th edition**. Progress is saved with the learner's attempt, so they can leave and come back where they were.

## Adding the package straight to a course

On the result page an administrator who may change courses can pick a course and click **Add to the course**. The package is then unpacked into the LMS's SCORM folder, written into the SCORM tables and put at the end of the course's learning objects as a SCORM object, exactly what the SCORM upload inside a course does, without the download and upload. A package with several lessons becomes one SCORM object with several lessons inside.

- Only the courses the administrator may work on are offered, and the course is checked again when the button is used. It needs the same permission as changing a course.
- The package is checked again against the LMS's rules before anything is written, and the course's free disk space is checked and used like any other file added to the course.
- If any step fails, everything done before it is undone: the rows, the files and the used space. The message says what went wrong, and the package can still be downloaded.
- The same package cannot be added twice to the same course; it can be added to other courses.
- A site that keeps course files outside its own server (a remote storage method) is not supported for this; the page says to download and upload by hand.
- The step that writes the SCORM tables (`Import/ScormDbWriter.php`) uses the same LMS classes, tables and undo as the LMS's own SCORM upload (`appLms/modules/scorm/scorm.php`, `insitem`). A test compares the two, so a change in the LMS shows up. It is the one part that needs a real LMS to be tried.

## For the rest of the Course Creator: a course written as text

`Plugin\CourseCreator\Scorm\Api::storeCourse($course, '1.2' | '2004', $userId)` makes a finished package from a course draft (the "Export as a SCORM package" button), kept for the administrator exactly like one made from uploaded files. It needs only arrays and strings: `title`, an optional `intro` (title, html) and `modules` (each with a title and lessons with a title and html).

## What has been run

- `php plugins/CourseCreator/tests/scorm/scorm_converter.php` and `node plugins/CourseCreator/tests/scorm/runtime.test.js` (67 checks), which need no database and no browser. They build real Word, PowerPoint, text, picture and PDF files on the fly, check the zip, the manifest and every name against the LMS rules, and, where ffmpeg is installed, convert a real AVI to MP4 and check that ffmpeg itself reads the result.
- A package with one lesson of each kind was opened in a real browser (the Chromium of the desktop app) inside a pretend SCORM 1.2 LMS: the video completed only when played through (skipping the video earned nothing), the Word page, the slides, the embedded PDF button, the picture and the text lesson each completed the way described. That also found, and fixed, a case where a browser that does not send scroll events would never complete a document.
- Not run: SCORM 2004 in a browser (tested against a pretend 2004 LMS in Node only), real PDF page conversion with pdftoppm (not installed on the test computer; tested with a stand-in), and the whole thing inside a real LMS, on MSSQL and MySQL. That includes **Add to the course**: its steps are tested with stand-ins for the LMS (order, undo on every failure, disk space, permissions), and its LMS part is compared with the LMS source, but it has never written to a real database. **The first real test should be: convert three small files, add the package to a test course with the button, open it as a learner and check the completion in the course report.**

## Install

Nothing to install: it comes with the Course Creator and makes no tables. If you had the plugin **SCORM Converter**, deactivate and uninstall it after updating the Course Creator (its settings `coursecreator_scorm_*` are now `coursecreator_scorm_*` and are not copied; packages already added to courses are normal SCORM objects and stay). Then install ffmpeg and poppler-utils on the server if you want the extra formats.
