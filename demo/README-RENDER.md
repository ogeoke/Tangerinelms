# Tangerine365 AI demo on Render

The same throwaway demo as `README-RAILWAY.md` (invented data, a pretend AI inside the image, **no real keys, ever**), on Render instead. Read `README-RAILWAY.md` first for what the demo is and who to sign in as. Only the hosting steps differ.

**What was and was not checked:** the image and its variables (`MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`, `MYSQLDATABASE`, `DEMO_ADMIN_PASSWORD`, `DEMO_LEARNER_PASSWORD`, `PORT`) are the ones the demo has been tested with against MySQL 8. These Render steps themselves were written from Render's documentation and have **not** been tried on Render. Render has no managed MySQL, so the database is a second service that runs MySQL.

## The quick way: one file (`render.yaml`)

The file `render.yaml` at the top of this branch describes both services. In render.com: **New + > Blueprint**, connect `ogeoke/tangerinelms`, choose the branch **`test/railway-demo`**, **Apply**. Render makes the MySQL service and the demo, wires the five database variables between them and makes every password itself. When the web service has built (the logs end with "Demo built."), open its **Environment** tab to read `DEMO_ADMIN_PASSWORD` and `DEMO_LEARNER_PASSWORD`, then sign in as `demoadmin` / `maria.santos`.

It was written from Render's Blueprint documentation and **has not been tried on Render**. The one setting most likely to need a change is `dockerCommand: mysqld --datadir=/data/mysql` on the database: it keeps the data in a folder of the disk (a new disk holds a `lost+found` folder, which MySQL will not start beside) and assumes Render passes it to the image's own start script, as Docker does. If the database logs say it could not start, open the `demo-mysql` service > **Settings** and look at *Docker Command*; if Render replaced the image's start script, remove the command and the disk's mount path `/data`, mount the disk at `/var/lib/mysql` instead, and put a folder-less data directory right: ask for help with the log line. The plans are the cheapest: the web service `free`, the database `starter` (the only paid part). If the first build runs out of memory, set the web service's plan to `starter` and deploy again.

If you would rather click through it yourself, the steps are below.

## Steps (about 15 minutes, in render.com)

1. **Database first.** **New + > Private Service** > *Deploy an existing image* > image `mysql:8.0`.
   - Name it `demo-mysql`. Pick the **cheapest paid** instance type (private services and databases have no free type on Render; check the price Render shows).
   - **Environment:** `MYSQL_ROOT_PASSWORD` = a long random value; `MYSQL_DATABASE` = `demo`; `MYSQL_USER` = `demo`; `MYSQL_PASSWORD` = another long random value.
   - **Docker Command:** `mysqld --datadir=/data/mysql --innodb-buffer-pool-size=64M --performance-schema=OFF --max-connections=30` (the data goes in a folder of the disk, not the disk's top: a new disk holds a `lost+found` folder, which MySQL will not start beside; the other options keep MySQL small enough for the cheapest size).
   - **Disk:** add one, mount path `/data`, 1 GB is enough.
   - Create it and wait until it says *Live*.
2. **The demo.** **New + > Web Service** > *Build and deploy from a Git repository* > connect `ogeoke/tangerinelms`.
   - **Branch:** `test/railway-demo` (no other branch).
   - **Language/Runtime:** Docker. Leave *Dockerfile path* as `./Dockerfile` and the root directory empty.
   - Instance type: **Free** is enough to try (it sleeps after a while without visitors and takes about a minute to wake; the data is in the database, so it stays). If the first start runs out of memory, change it to the next size up and deploy again.
   - **Environment variables:**

     | Name | Value |
     | --- | --- |
     | `MYSQLHOST` | `demo-mysql` (the name of the private service) |
     | `MYSQLPORT` | `3306` |
     | `MYSQLUSER` | `demo` |
     | `MYSQLPASSWORD` | the `MYSQL_PASSWORD` of step 1 |
     | `MYSQLDATABASE` | `demo` |
     | `DEMO_ADMIN_PASSWORD` | a new long random value of your own |
     | `DEMO_LEARNER_PASSWORD` | another one |

   - **Advanced > Health Check Path:** `/`.
3. **Create Web Service.** Render builds the image, then starts it. The first start builds the demo and takes **two to four minutes** (the logs end with "Demo built."). Open the address Render shows (`https://<name>.onrender.com`).
4. Sign in as `demoadmin` or `maria.santos` with the two passwords you set.

## If something is wrong

- *"No database address" in the logs:* `MYSQLHOST` is missing. *"The database does not answer":* the private service is not *Live* yet, or its name is not the one in `MYSQLHOST`. Redeploy the web service after it is.
- *Render says the service did not open a port in time:* the demo listens on port 80 and on Render's `PORT`; a slow first build can pass the wait. Press **Manual Deploy > Deploy latest commit**; the second start skips the build.
- *Start over:* in the web service, **Manual Deploy > Clear build cache & deploy** is not enough; delete the `demo-mysql` disk's data by deleting the private service and making a new one (step 1), then redeploy.
- *Cost:* the database is paid (Render has no free one); the web service can be free. Delete both when you are done (**Settings > Delete Service**), and delete the disk with the database.
- *Free web instances* go to sleep and restart on a request; the database is a separate service, so the demo data stays, but the first page after a sleep is slow.

## If you would rather use a database outside Render

Any MySQL 8 database will do: put its host, port, user, password and database name in the five `MYSQL...` variables and skip step 1. Some outside services require an encrypted connection; the demo connects without one, so choose one that allows that, or use the private service above.

## Security

No key or password is in this repository. Set your own two demo passwords. Never put a real AI, e-mail or payment key in this service. Do not reuse a password from anywhere else.
