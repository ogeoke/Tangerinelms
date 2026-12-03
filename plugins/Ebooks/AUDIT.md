# Ebooks: audit log events

Every event is written to the LMS audit log (Admin > Audit log) with the category `ebooks`. An event says WHAT was done and to WHICH thing (the book or category id), never what a person typed (titles, descriptions) and never what a learner read. Nothing is written when a learner only opens or reads a book; a download is the one learner action that is recorded, because it takes a copy out of the LMS.

| Event type | When | Context |
|---|---|---|
| `ebooks.book_added` | an administrator adds a book, one at a time or among many (then the context also says `Bulk: yes`) | book id; format; size |
| `ebooks.book_updated` | an administrator changes a book (its details, its cover or its file), or puts the ticked books in a category (then `Category set: yes`, `Batch: yes`) | book id; whether the file was replaced |
| `ebooks.book_published` | a book is published (when added as published, or from the list) | book id |
| `ebooks.book_unpublished` | a book is taken back to draft | book id |
| `ebooks.book_deleted` | an administrator removes a book, with its files and its readers' progress | book id |
| `ebooks.category_added` | a category is added | category id |
| `ebooks.category_renamed` | a category is renamed | category id |
| `ebooks.category_deleted` | a category is removed (its books stay without a category) | category id |
| `ebooks.assignment_changed` | the people, groups, departments, roles or levels a book is assigned to were changed with the people selector (a save that changes nothing writes nothing) | book id; how many were added and removed |
| `ebooks.book_downloaded` | a learner downloads the file of a book that allows it (in the LMS or through the mobile API, then the context also says `Via: API`) | book id; format |
| `ebooks.settings_updated` | the Ebooks settings are saved | the changed settings, old and new value |

An action on several ticked books (publish, unpublish, remove, category) writes one event for each book, with the extra context `Batch: yes`.

A test (`tests/ebooks_mysql.php`) fails when this list and the event types in the code differ.
