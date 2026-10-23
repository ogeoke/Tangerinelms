# Tangerine365 AI demo on your own computer (free)

The same throwaway demo as `README-RAILWAY.md`, started with Docker on **your own computer**: no hosting account, no cost, no time limit. Only your computer can open it (`http://localhost:8080`). Invented data only, a pretend AI inside the image, **no real keys, ever**.

## What you need once

**Docker Desktop** (Windows, Mac or Linux), installed and running (the whale icon in the taskbar). Nothing else.

## Start it

1. Get this branch (`test/railway-demo` of `ogeoke/tangerinelms`) onto your computer: on GitHub choose the branch, then **Code > Download ZIP**, and unzip it; or `git clone -b test/railway-demo https://github.com/ogeoke/tangerinelms.git`.
2. Open the folder. Then either:
   - **Windows:** double-click **`Start-Demo.bat`**.
   - **Mac:** double-click **`Start-Demo.command`** (the first time: right-click > Open).
   - **Any computer:** open a terminal in the folder and run `docker compose -f docker-compose.demo.yml up --build`.
3. **The first start takes about five minutes** (it builds the demo; the window ends with **`Demo built.`**). Later starts take under a minute.
4. Open **http://localhost:8080** and sign in (see `README-RAILWAY.md` for what to look at):
   - Administrator: `demoadmin` / `DemoAdmin2026x`
   - Learner: `maria.santos` / `DemoLearner2026x`

## Stop it, or start over

- **Stop:** close the window, or press `Ctrl+C`, or run `docker compose -f docker-compose.demo.yml down`. The data stays for the next start.
- **Delete the demo data and begin again:** `docker compose -f docker-compose.demo.yml down -v`, then start it again (it builds itself again).
- **Your own passwords:** make a file called `.env` next to `docker-compose.demo.yml` with the two lines `DEMO_ADMIN_PASSWORD=...` and `DEMO_LEARNER_PASSWORD=...`. The defaults above are public (they are written here), which is fine because only your computer can reach the demo; do not put the demo on the internet with them.

## If something is wrong

- *"port is already allocated" / 8080 is in use:* another program uses port 8080. Change `127.0.0.1:8080:8080` in `docker-compose.demo.yml` to `127.0.0.1:8090:8080` and open `http://localhost:8090`.
- *The window says the database is unhealthy:* wait a minute and start again; the database needs a moment the very first time.
- *Docker says it cannot connect to the daemon:* Docker Desktop is not running yet; start it and wait for its icon to say it is running.

## What was and was not checked

The database half of `docker-compose.demo.yml` was started and used, and the demo was built from scratch on it as its own (non-administrator) database user with the build steps of `demo/entrypoint.sh`; the demo check (`node demo/check_demo.js`) then passed against that build. The image itself (`Dockerfile`, Apache) is the one Railway built, unchanged, but **the compose file was not run end to end as Docker containers** (the image build needs the internet, which was not available where this was written). If it does not start, copy the last lines of the window and send them.
