# Content Marketplace: audit log events (free course library and orders)

The library and the orders write what happened (never the words of a course, a description or a request) to the LMS audit log (Admin > Audit log), category `marketplace`. Recording is best effort: it can never stop the work being recorded. The events are made through `src/Support/Audit.php`. The partner "I want this course" request keeps its own event (`marketplace.course_requested`, written by the controller).

The first column is checked by a test: an event type in the code that is not listed here, or listed here and not in the code, fails `php plugins/Marketplace/tests/library.php`.

| Event type | When | Context |
| --- | --- | --- |
| `marketplace.course_requested` | an administrator sent a request for a partner course (the "I want this course" form) | the number of users and the total |
| `marketplace.library_created` | Zercom added a free course to the library (as a draft) | the size of the package |
| `marketplace.library_updated` | Zercom replaced the package of a free course (the version goes up) | the new version |
| `marketplace.library_published` | Zercom published a free course: client sites can see it | the status |
| `marketplace.library_withdrawn` | Zercom withdrew a free course: client sites no longer see it | the status |
| `marketplace.site_created` | Zercom registered a client site and made its key | the site id |
| `marketplace.site_status` | Zercom blocked a client site, or let it read the library again | the site id and the new status |
| `marketplace.free_course_added` | a course of the marketplace was added to this LMS (result `success`: it is delivered or live; `failed`: it could not be added, with the reason) | the source (free or partner), the course id and the status, or the reason |
| `marketplace.order_cancelled` | an administrator cancelled a request that was not live yet | the source |

Showing the library and a course preview is not recorded: it only reads.
