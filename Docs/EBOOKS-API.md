# Ebooks API (mobile app and integrations)

The Ebooks library for the app: the same books, order and rules as the Ebooks screens of the LMS. Which books are visible to the company (the "Visible to all users" tick on a book), which books are required reading for a person, and whether a book may be downloaded are chosen by an administrator in the LMS; this API never changes them. A person can only change their own reading progress and favourite marks.

Code: `api/lib/api.ebooks.php` (routes) and `plugins/Ebooks/src/Integration/MobileApi.php` (what each route returns, from the same services as the learner screens). Tests: `plugins/Ebooks/tests/api_mysql.php`.

## How to call

`https://<site>/api/ebooks/<method>`, with the token from `/api/auth/authenticate`, sent the same way as for the other REST APIs (see `Docs/GAMIFICATION-MOBILE-API.md`).

Answers: `{ "success": true, "message": "...", "data": { ... } }`, or `{ "success": false, "message": "..." }` with the status. The file routes (`cover`, `file`, `asset`, `download`) answer with the file itself when they succeed.

| Status | Meaning |
|---|---|
| 401 | nobody signed in |
| 403 | the book does not allow downloading (`download` only) |
| 404 | the plugin is not active or the library is switched off; or the book is not found (it does not exist, it is hidden, or it belongs to another company: all answered the same way) |
| 405 | a change called with GET |
| 422 | a required value is missing |
| 500 | an unexpected error (nothing about it is shown to the app) |

## Endpoints

| Call | What it does / returns |
|---|---|
| `GET library` `q` (search words), `category` (a category id) | `recent` (the books the person has started and not finished, newest first, at most 8), `books` (all the visible books, or the result of the search or category), `favourites`, `categories` (`id`, `name`), `search`, `category` |
| `GET book` `id` | One book, as in the lists, with its `description` |
| `GET cover` `id` | The cover picture (a file). 404 when the book has none (`hasCover` tells) |
| `GET file` `id` | The PDF for reading (a file, with `Range` support so a reader can ask for pieces). 404 for an EPUB: an EPUB is read with `chapter` |
| `GET chapter` `id`, `i` (chapter number from 1) | One chapter of an EPUB as safe HTML: `index`, `total`, `html`. The pictures in it point to `ebooks/asset?id=...&p=...` and need the same token |
| `GET asset` `id`, `p` | A picture of an EPUB (a file), the `p` given in the chapter html |
| `GET download` `id` | The file to keep, only when the book allows it (`canDownload`); 403 otherwise. Written to the audit log |
| `POST progress` `id`, `position` (the page of a PDF or the chapter of an EPUB), `total` | Saves where the person is. Returns `position`, `total`, `percent`, `finished` |
| `POST favourite` `id` | Switches the favourite mark. Returns `favourite` (the new state) |

A book in the lists and in `book`: `id`, `title`, `author`, `category` (`id`, `name`), `format` (`pdf` or `epub`), `pages`, `size` (bytes), `hasCover`, `required` (an administrator added this person, a group or a role to it as required reading), `favourite`, `canDownload`, `progress` (null until opened, else `position`, `total`, `percent`, `finished`, `lastReadAt`).

## Rules

* The person is the token's user; the company is theirs, never a request value. Books of other companies never appear and are "not found".
* Only books that are visible to all users are returned. A hidden book is "not found", even for a person it was added to as required reading.
* There is no due date: required reading is only a label.
* An EPUB is never sent as a file (only through `chapter`, which strips scripts, forms and outside pictures), unless the book allows downloading.
* A download is written to the audit log (`ebooks.book_downloaded`, with the context `Via: API`). Opening or reading a book is not recorded.
