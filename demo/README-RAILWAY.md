# Tangerine365 AI demo on Railway

A **throwaway demo site** so you can click through the AI features. Read this first:

- **Invented data only.** Six pretend learners, three small courses with invented lesson text, one pretend administrator. No real customer, learner or production data, and nothing in this folder connects to your real servers.
- **The AI is a pretend AI**, a small program inside the same container. It answers from the course text and draws grey pictures. It shows what the screens look like and how they behave. **It does not show how good a real AI's answers are.**
- **It is not your test site.** It is built from scratch on an empty database each time. Delete the project when you are done.
- No password, key or token is stored in this repository. You choose the passwords in Railway (or leave the demo defaults below, which only protect invented data).

## What you do (about 10 minutes, all in railway.com)

1. **New Project → Deploy from GitHub repo** → choose this repository. Then open the new service → **Settings → Source → Branch** and pick `test/railway-demo`. (Do not use another branch.) The service builds from the `Dockerfile` at the top of the branch.
2. In the same project: **+ New → Database → Add MySQL.**
3. Open the **web service → Variables** and add these five, using Railway's "reference" form so they follow the database:

   | Name | Value |
   | --- | --- |
   | `MYSQLHOST` | `${{MySQL.MYSQLHOST}}` |
   | `MYSQLPORT` | `${{MySQL.MYSQLPORT}}` |
   | `MYSQLUSER` | `${{MySQL.MYSQLUSER}}` |
   | `MYSQLPASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
   | `MYSQLDATABASE` | `${{MySQL.MYSQLDATABASE}}` |

   (If you renamed the MySQL service, use its name instead of `MySQL`.) Optional: `DEMO_ADMIN_PASSWORD` and `DEMO_LEARNER_PASSWORD` to choose your own passwords.
4. **Settings → Networking → Generate Domain.** Railway gives you an address.
5. Wait. The first start builds the whole demo and takes **two to four minutes** (the **Deploy Logs** end with "Demo built."). Open the address.

## Who to sign in as

| Who | User name | Password (default) | What to look at |
| --- | --- | --- | --- |
| Administrator | `demoadmin` | `DemoAdmin2026x` | Course Creator (AI), Admin Insights, AI usage and limits (Administration area) |
| Learner | `maria.santos` (also `tunde.bello`, `aisha.khan`, `jan.kowalski`, `chidi.okafor`, `lena.fischer`) | `DemoLearner2026x` | open "Workplace Fire Safety" and press **Course help** (bottom right) |

(Do not sign in as `admin`: this LMS asks for a second code for that user name.)

## Things to try

- As a learner, in **Workplace Fire Safety**: ask "How do I use a fire extinguisher?", press **Summarise**, **Practice quiz**, **New conversation**; ask something the course does not cover (it says so).
- As the administrator: **Course Creator (AI)** → describe a course → plan it → write a lesson → create the course (it is made closed, in preparation). **Admin Insights**: ask "Who has not started a course?". **AI usage and limits**: the counters move after you used the AI.

## If something is wrong

- *Blank page or error right after deploy:* open **Deploy Logs**. "No database address" means the five variables of step 3 are missing. "The database does not answer" means MySQL is not running yet: redeploy after it is.
- *Start over:* in the MySQL service, delete the database's data (or delete the MySQL service and add a new one) and redeploy; the demo rebuilds.
- Files made while you use it (pictures, uploads) disappear when the service redeploys. That is fine for a demo.

## Checking it without clicking

`node demo/check_demo.js https://your-address` (needs Node and Playwright) signs in as the learner and the administrator and tries every AI screen, then says PASS or lists what failed.

## What this demo proved, and what it did not

It runs the real LMS code of this branch (the AI plugins and their screens) in a real browser, on a database built from the product's own table definitions and migrations. It does **not** prove anything about a real AI company's service, picture requests, e-mail alerts, the mobile app, or load. See `plugins/AiCore/ROLLOUT.md` section 8 for those.
