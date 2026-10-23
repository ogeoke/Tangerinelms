# Tangerine365 AI demo on Railway

A **throwaway demo site** so you can click through the AI features. Read this first:

- **Invented data only.** Six pretend learners, three small courses with invented lesson text, one pretend administrator. No real customer, learner or production data, and nothing in this folder connects to your real servers.
- **The AI is a pretend AI**, a small program inside the same container. It answers from the course text and draws grey pictures. It shows what the screens look like and how they behave. **It does not show how good a real AI's answers are.**
- **It is not your test site.** It is built from scratch on an empty database each time. Delete the project when you are done.
- No password, key or token is stored in this repository. **Set your own two demo passwords in Railway** (step 3). The defaults in the table below are public, because they are written in this file: a demo that keeps them can be signed in to by anyone who finds its address.
- **Never put a real key in this demo** (no `OPENAI_API_KEY`, no `ANTHROPIC_API_KEY`, no e-mail or payment key). It uses a pretend AI and works without one. Real keys belong only on a separate test site, with a spending limit set at the AI company.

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

   (If you renamed the MySQL service, use its name instead of `MySQL`.) Also add `DEMO_ADMIN_PASSWORD` and `DEMO_LEARNER_PASSWORD`, each a new long random value of your own (not the defaults).
4. **Settings → Networking → Generate Domain.** Railway gives you an address.
5. Wait. The first start builds the whole demo and takes **two to four minutes** (the **Deploy Logs** end with "Demo built."). Open the address.

## Who to sign in as

| Who | User name | Password (default) | What to look at |
| --- | --- | --- | --- |
| Administrator | `demoadmin` | `DemoAdmin2026x` | Course Creator (AI), Admin Insights, AI usage and limits (Admin Area > Contents > AI Usage And Limits) |
| Learner | `maria.santos` (also `tunde.bello`, `aisha.khan`, `jan.kowalski`, `chidi.okafor`, `lena.fischer`) | `DemoLearner2026x` | open "Workplace Fire Safety" and press **Course help** (bottom right) |

(Do not sign in as `admin`: this LMS asks for a second code for that user name.)

## Things to try

- As a learner, in **Workplace Fire Safety**: ask "How do I use a fire extinguisher?", press **Summarise**, **Practice quiz**, **New conversation**; ask something the course does not cover (it says so).
- As the administrator: **Course Creator (AI)** → describe a course → plan it → write a lesson → create the course (it is made closed, in preparation). **Admin Insights**: ask "Who has not started a course?". **AI usage and limits**: the counters move after you used the AI.

## If something is wrong

- *Blank page or error right after deploy:* open **Deploy Logs**. "No database address" means the five variables of step 3 are missing. "The database does not answer" means MySQL is not running yet: redeploy after it is.
- *Start over:* delete the MySQL service, add a new one (**+ New > Database > Add MySQL**), point the five variables of step 3 at it and redeploy. On an empty database the demo notices it was never built and builds itself again (two to four minutes). There is no variable to change for this: the build number is written inside `demo/entrypoint.sh` (`DEMO_BUILD`), and only a developer raises it when the build steps change.
- *A leftover volume after deleting MySQL:* Railway can keep the old database's volume (mounted at `/var/lib/mysql`) on the canvas. The web service does not use it. Delete it from its Settings (**Delete Volume**) once deploys work; it only holds old invented data. Deleting a volume stops deploys of the service it is attached to, so do it when you are ready to redeploy.
- Files made while you use it (pictures, uploads) disappear when the service redeploys. That is fine for a demo.

## Checking it without clicking

`node demo/check_demo.js https://your-address` (needs Node and Playwright) signs in as the learner and the administrator and tries every AI screen, then says PASS or lists what failed.

## What this demo proved, and what it did not

It runs the real LMS code of this branch (the AI plugins and their screens) in a real browser, on a database built from the product's own table definitions and migrations. It does **not** prove anything about a real AI company's service, picture requests, e-mail alerts, the mobile app, or load. See `plugins/KnowledgeAssistant/ROLLOUT.md` section 8 for those.

## If Railway tells you its systems were accessed (22 October 2026 notice)

Railway told customers that stored environment variables may have been read. For this demo that means: the database login and the two demo passwords. Nothing else of value is in it, because it holds invented data and no real key. Still:

1. Check the notice on `status.railway.com` (type the address yourself; do not use links in an e-mail).
2. **Easiest:** delete the whole demo project and make a new one from this file when you need it. New projects get new random database passwords.
3. **Or rotate in place:** delete the MySQL service and add a new one (new random password); point the five variables of step 3 at it; set two new random values for `DEMO_ADMIN_PASSWORD` and `DEMO_LEARNER_PASSWORD`; redeploy. The old values stop working.
4. In Railway's account settings delete any token you do not recognise and reconnect GitHub.
5. If any real key (AI, e-mail, payment) was ever put in a Railway project, revoke it at the company that issued it, not only in Railway, and look at that company's own usage log for activity you do not recognise.
6. While Railway's builds are paused you cannot redeploy; wait for the status page to say they resumed.
