// Tries the AI screens of a running demo in a real browser. Usage: node demo/check_demo.js http://127.0.0.1:8099
// Needs Node and the playwright package (PLAYWRIGHT_MODULE=/path/to/playwright if it is not installed next to the script).
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = (process.argv[2] || 'http://127.0.0.1:8099').replace(/\/$/, '');
const adminPw = process.env.DEMO_ADMIN_PASSWORD || 'DemoAdmin2026x';
const learnerPw = process.env.DEMO_LEARNER_PASSWORD || 'DemoLearner2026x';
const failed = [];
const ok = (name, cond, detail) => { console.log((cond ? 'ok   ' : 'FAIL ') + name + (cond ? '' : '  ' + (detail || ''))); if (!cond) failed.push(name); };

async function signIn(browser, user, pw) {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(base + '/index.php');
    await page.fill('input[name="login_userid"]', user);
    await page.fill('input[name="login_pwd"]', pw);
    await Promise.all([page.waitForNavigation().catch(() => {}), page.click('button[type=submit],input[type=submit]')]);
    await page.waitForTimeout(1000);
    return page;
}
const stillSignedIn = (page) => !/logged_out|homepage\/login|FormaAuth/.test(page.url());

(async () => {
    const browser = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
    try {
        const learner = await signIn(browser, 'maria.santos', learnerPw);
        await learner.goto(base + '/appLms/index.php?modname=course&op=aula&idCourse=1');
        await learner.waitForTimeout(1500);
        ok('learner opens a course and sees the Course help button', (await learner.locator('.ca-trigger').count()) > 0, learner.url());
        await learner.evaluate(() => document.querySelector('.ca-trigger') && document.querySelector('.ca-trigger').click());
        await learner.fill('.ca-input', 'How do I use a fire extinguisher?');
        await learner.keyboard.press('Enter');
        await learner.waitForTimeout(4000);
        const chat = await learner.innerText('.ca-messages').catch(() => '');
        ok('Course help answers from the course', /extinguisher/i.test(chat) && !/Failed to start|could not answer/i.test(chat), chat.slice(0, 200));
        ok('learner still signed in', stillSignedIn(learner), learner.url());

        const admin = await signIn(browser, 'demoadmin', adminPw);
        await admin.goto(base + '/appLms/index.php?r=alms/admininsights/show');
        await admin.fill('#ai-question', 'Who has not started a course?');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('#ai-ask button[type=submit]')]);
        await admin.waitForTimeout(1000);
        ok('Admin Insights answers and the administrator stays signed in', stillSignedIn(admin) && /Enrolled but not started/.test(await admin.innerText('body')), admin.url());

        await admin.goto(base + '/appLms/index.php?r=alms/coursecreator/show');
        await admin.fill('#cc-newcourse textarea >> nth=0', 'A short course on safe lifting for warehouse staff');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('#cc-newcourse button[type=submit]')]);
        await admin.waitForTimeout(1000);
        ok('Course Creator plans a course', /coursecreator\/course/.test(admin.url()) && stillSignedIn(admin), admin.url());

        await admin.goto(base + '/appLms/index.php?r=adm/aicore/usage');
        ok('AI usage and limits opens', /AI usage and limits/.test(await admin.innerText('body')), admin.url());
    } catch (e) {
        ok('no crash', false, String(e).slice(0, 300));
    }
    await browser.close();
    console.log(failed.length ? '\nFAILED: ' + failed.join('; ') : '\nPASS');
    process.exit(failed.length ? 1 : 0);
})();
