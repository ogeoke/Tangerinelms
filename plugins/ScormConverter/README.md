# SCORM Converter

Turns the files an author already has into a **SCORM package** that tells the LMS when the learner has completed it.

No AI, and no dependency on any other plugin. Administrators open **SCORM Converter** in the course menu (next to Course Recommender), choose up to 20 files, and download one zip. They then upload it to a course as a SCORM learning object, in the normal way.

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

## For other plugins: a course written as text

`Plugin\ScormConverter\Api` lets a plugin that has a course as text (the Course Creator, for one) hand it over and get a finished package, kept for the administrator exactly like one made from uploaded files, with a result page to download it or add it to a course:

```php
require_once _plugins_ . '/ScormConverter/Plugin.php';   // only if the file exists
if (\Plugin\ScormConverter\Api::available()) {
    $made = \Plugin\ScormConverter\Api::storeCourse([
        'title'   => 'Course name',
        'intro'   => ['title' => 'About this course', 'html' => '<p>...</p>'],        // optional
        'modules' => [['title' => 'Module', 'lessons' => [['title' => 'Lesson', 'html' => '<p>...</p>']]]],
    ], '1.2', $userId);                                  // or '2004'
    // $made['url'] is the result page to send the administrator to
}
```

The caller needs no dependency on this plugin. Each lesson becomes one SCO, completed by reaching its end; modules become headings in the course outline. The HTML of every lesson goes through `HtmlGuard`, which keeps only plain text tags (paragraphs, headings, lists, bold, italic, underline, tables) and removes everything else, so what the caller sends cannot put a script or a picture into a package through the HTML. Lessons with no text are left out and reported.

**Pictures (version 1.2).** A lesson may bring `images`: a list of `['bytes' => <a PNG, JPEG or WebP file>, 'alt' => 'text']`, and its HTML puts each where it goes with a paragraph that holds only `[[image:N]]` (N from 0). The picture is checked here (a real PNG, JPEG or WebP of up to 3 MB, at most 12 a lesson), written as a file of the lesson's folder in the package, and shown as `<figure><img src="media/picture-N.jpg" alt="..."></figure>` where its place was. A place with no good picture is left out; a picture with no place is not packaged. `Api::takesPictures()` tells a caller whether this converter does this: an older one would show the place as text, so a caller must leave pictures out when it is false or missing.

## What is not converted

- Old `doc` and `ppt`, spreadsheets, OpenDocument, RTF: save them as docx, pptx or PDF first. The message says so.
- Of a PowerPoint: the design (colours, fonts, positions), animations, sound, video, charts and speaker notes. A presentation that is mostly diagrams is better sent as a PDF.
- Of a Word file: headers, footers, comments, links, text boxes, drawings that are not pictures.
- SVG pictures, web pages and zip files are refused (SVG and HTML can carry scripts; a zip may already be a SCORM package, which can be uploaded as it is).
- Video quality is not touched for mp4/webm. A very large file is limited by the server's upload limit (shown on the screen), not by the plugin.

## What the server needs

- PHP with the `zip` and `dom` extensions (the PDF reader of the other plugins is not needed).
- **ffmpeg** for the video and audio formats browsers cannot play. Without it those files are refused with a clear message. Setting `scormconverter_ffmpeg_path` (default `ffmpeg`).
- **pdftoppm** (poppler-utils) for PDF page pictures. Without it PDFs are embedded. Setting `scormconverter_pdftoppm_path` (default `pdftoppm`).
- PHP must be allowed to start programs (`proc_open`) for the two above. Programs are started with a list of arguments, never through a shell, with a time limit, so a file name cannot change the command.
- Free disk space: a package is built in a work folder that is removed afterwards, and the finished zip is kept for a day.

The screen shows which of the two programs it found.

## Settings

| Setting | Default | Meaning |
| --- | --- | --- |
| `scormconverter_enabled` | on | switch of this plugin |
| `scormconverter_max_upload_mb` | 500 | most MB for one conversion (never more than the server's `upload_max_filesize` and `post_max_size`) |
| `scormconverter_scorm_version` | 1.2 | the version offered first: `1.2` or `2004` |
| `scormconverter_media_percent` | 90 | share of a video or audio that must be played |
| `scormconverter_pdf_mode` | auto | `auto`, `pages` or `embed` |
| `scormconverter_pdf_confirm_seconds` | 20 | wait before "I have finished reading" for an embedded PDF |
| `scormconverter_max_pdf_pages` | 200 | most pages made into pictures |
| `scormconverter_retention_hours` | 24 | how long a finished package can be downloaded |
| `scormconverter_ffmpeg_path`, `scormconverter_pdftoppm_path` | ffmpeg, pdftoppm | the programs (a plain name or path, no spaces or shell characters) |

## Safety

- **The LMS's own rules are applied before a package is handed over.** The LMS refuses a whole package that contains a file the server could run, or an unsafe path. The converter checks every name in the zip against the same list (a test compares the two lists with the LMS source) and allows only the file types it writes. Nothing from an uploaded file becomes a script or a page: the pages are made from fixed templates, and the only scripts in a package are the player (`shared/scorm-runtime.js`) and a block of settings.
- **Names**: an uploaded name is never used as it is. Package names are plain lower-case letters, digits and dashes with one dot before the extension.
- **What a file really is** is decided from its first bytes, not from its name or the browser's word. A text file renamed to `.pdf`, a script renamed to `.png`, a zip renamed to `.docx` are refused.
- **Word and PowerPoint files are read as hostile**: at most 10,000 parts, 30 MB per part and 400 MB in all once unpacked; XML that declares a document type or entities is refused (no entity tricks, nothing fetched); relationships cannot leave the file; a picture is only copied if its bytes are really a picture; everything typed is escaped, and the only tags that come out are the ones the converter writes.
- **Access**: the screen needs the menu permission; converting needs a POST with a per-session token; a finished package can be opened or downloaded only by the administrator who made it, in the tenant it was made for, by a random 32-character token. The folder is closed to the web server, and packages and work folders are deleted after the retention time.
- **Audit**: each conversion is recorded (number of files, types, version, size; not the names or the content).

## Known limits

- The pages learners see are in English.
- A SCORM 2004 package has no sequencing rules; each lesson is independent.
- Completion of a document is "reached the end" or "said so after a wait": it shows the learner was offered the whole document, not that they read it.
- Playing video needs a browser that plays H.264/AAC MP4 (all current ones do). An mp4 that uses another codec (for example HEVC from some phones) will not play everywhere; ffmpeg is not run on files that are already mp4.

## What has been run

- `php plugins/ScormConverter/tests/scorm_converter.php` (313 checks) and `node plugins/ScormConverter/tests/runtime.test.js` (67 checks), which need no database and no browser. They build real Word, PowerPoint, text, picture and PDF files on the fly, check the zip, the manifest and every name against the LMS rules, and, where ffmpeg is installed, convert a real AVI to MP4 and check that ffmpeg itself reads the result.
- A package with one lesson of each kind was opened in a real browser (the Chromium of the desktop app) inside a pretend SCORM 1.2 LMS: the video completed only when played through (skipping the video earned nothing), the Word page, the slides, the embedded PDF button, the picture and the text lesson each completed the way described. That also found, and fixed, a case where a browser that does not send scroll events would never complete a document.
- Not run: SCORM 2004 in a browser (tested against a pretend 2004 LMS in Node only), real PDF page conversion with pdftoppm (not installed on the test computer; tested with a stand-in), and the whole thing inside a real LMS, on MSSQL and MySQL. That includes **Add to the course**: its steps are tested with stand-ins for the LMS (order, undo on every failure, disk space, permissions), and its LMS part is compared with the LMS source, but it has never written to a real database. **The first real test should be: convert three small files, add the package to a test course with the button, open it as a learner and check the completion in the course report.**

## Install

Install and activate **ScormConverter** in the Plugin Manager. It makes no tables. Then install ffmpeg and poppler-utils on the server if you want the extra formats.
