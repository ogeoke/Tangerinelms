# Ebooks

A library of books (PDF and EPUB) for every learner of the company, read in the browser on any device. Administrators upload and organise the books and see who reads what. Every company sees only its own books.

## Who sees what

* **Learners** (learner area > Ebooks): every **published** book of their own company, whatever their role. Drafts are never shown. A person can search, filter by category, open a book, read it, mark favourites and carry on where they stopped.
* **Required reading:** an administrator chooses people, groups, departments, company roles or levels for a book (the people selector of the LMS). It does not decide who may *see* the book (everybody may); it makes the book appear under "Assigned to you" for those people, with the book's due date and an "Overdue" tag until they finish it. A person who joins a chosen group gets the book at once.
* **Administrators** (Admin > Contents > Ebooks, permissions `view` and `manage` of the administrator profile): add, change, publish, unpublish and remove books, categories, required reading, who is reading, settings.

## The reader

* **PDF:** pdf.js (Mozilla, Apache-2.0, shipped in `assets/vendor/pdfjs`, no outside link), one page at a time, zoom, swipe on phones.
* **EPUB:** read on the server (`src/Service/EpubReader.php`): the browser gets one safe chapter at a time, with a table of contents and a text size. Scripts, styles, frames, forms, SVG, every attribute except a picture's source and an outside link's address are dropped; a link inside the book is not followed; a path is checked against the zip, never the disk.
* **Progress:** the page (PDF) or chapter (EPUB) is saved a moment after each turn, the percent is worked out on the server, reaching the last page or chapter finishes the book (once; going back does not undo it).
* **Name over the pages:** a book can have the reader's name written faintly over its pages (setting `ebooks_watermark` and a switch on the book). It is a deterrent, not a lock; the same is true of the download switch. The upload screen says so.

## Bulk upload

*Bulk upload* (administrator screen): the first section is the drop zone (or *Choose files*); below it the chosen books are listed, each with its own **category** and **status** (draft by default), and a "same for all" shortcut. At most **10 books at a time** (the screen says so; the server counts per bulk upload too). Each file becomes a book of its own; its title and author come from the file (EPUB details, PDF information) or from its name; a file already in the library is not added again; a bad file is refused with its reason and does not stop the rest. In the book list, tick books and publish, unpublish, put them in a category or remove them.

## Language management

Every text of the plugin goes through `Text::t('...')` (the English text is the source) and is looked up in the Language management (module `ebooks`) under a key made from it (`_EBK_<first words>_<hash>`); without a translation the English text shows. `tests/texts.php --write` finds all the texts and writes them into `translations/lang[english].xml` (between two marker lines); the Plugin Manager imports that file when the plugin is installed or **updated** (the version is raised when texts are added, so the Plugin Manager shows *Update*). The menu entry, the permissions and the labels of the settings are in the same file, written by hand. A test fails when the file is out of date or a screen has a text outside a translation call.

## Files

A book is kept under a random name (`<32 hex>.pdf|epub`) in `files/appLms/ebooks/<tenant>/`, a folder with a server rule that refuses direct requests; the plugin gives a file out only after it has checked: signed in, plugin on, book published, same company. The kind of file is checked by what it is (the `%PDF-` mark; a zip with a readable EPUB structure), not by its name. A cover is a JPG, PNG or WebP up to 2 MB (an EPUB brings its own).

## Settings

`ebooks_enabled` (library on or off), `ebooks_max_mb` (biggest file, default 100; the server's own limits still apply), `ebooks_storage_mb` (space for all the books of a company, 0 = no limit), `ebooks_watermark`.

## Core files touched

* `config/multiuserselector.php`: the entry `ebookassign` for the people selector.
* `lib/Processors/Access/EbookassignAccessProcessor.php`: sends the administrator back to the book after the selector.

## Tests

`tests/ebooks_mysql.php` (needs a scratch MySQL database; see the top of the file): uploads accepted and refused, company separation, library, favourites, progress, required reading and its due date, the safe reading of an EPUB, removal with files, and that `AUDIT.md` lists exactly the events the code writes.

Audit events: `AUDIT.md`.
