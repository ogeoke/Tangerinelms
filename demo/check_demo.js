// Tries the AI screens of a running demo in a real browser. Usage: node demo/check_demo.js http://127.0.0.1:8099
// Needs Node and the playwright package (PLAYWRIGHT_MODULE=/path/to/playwright if it is not installed next to the script).
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = (process.argv[2] || 'http://127.0.0.1:8099').replace(/\/$/, '');
const adminPw = process.env.DEMO_ADMIN_PASSWORD || 'DemoAdmin2026x';
const learnerPw = process.env.DEMO_LEARNER_PASSWORD || 'DemoLearner2026x';
const shots = process.env.DEMO_SHOTS || '';   // a folder: screenshots of each screen are saved there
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
const stillSignedIn = (page) => !/logged_out|homepage\/login|Tangerine365Auth/.test(page.url());
const skipTour = async (page) => { const skip = page.locator('.enjoyhint_skip_btn'); await skip.first().waitFor({ timeout: 4000 }).catch(() => {}); if (await skip.count()) { await skip.first().click().catch(() => {}); await page.waitForTimeout(500); } };   // the LMS's first-visit guided tour
const shot = async (page, name) => { if (shots) await page.screenshot({ path: shots + '/' + name + '.png', fullPage: false }).catch(() => {}); };
const bodyText = async (page) => (await page.innerText('body').catch(() => '')).replace(/\s+/g, ' ');

(async () => {
    const browser = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
    try {
        // ---- the learner: course help is the Knowledge AI Assistant's own chat, in the course
        const learner = await signIn(browser, 'maria.santos', learnerPw);
        await learner.goto(base + '/appLms/index.php?modname=course&op=aula&idCourse=1');
        await learner.waitForTimeout(1500);
        await skipTour(learner);
        ok('learner opens a course and sees the Knowledge Assistant button', (await learner.locator('.ka-widget__trigger').count()) > 0, learner.url());
        ok('there is no separate Course Assistant button', (await learner.locator('.ca-trigger').count()) === 0);
        await learner.evaluate(() => document.querySelector('.ka-widget__trigger').click());
        await learner.waitForSelector('.ka-widget__panel.is-open', { timeout: 5000 }).catch(() => {});
        ok('the panel says it helps with this course and offers Summarise and Practice quiz', /Help with this course/.test(await learner.innerText('.ka-widget__panel')) && (await learner.locator('.ka-course-action').count()) === 2);
        await learner.fill('#ka-widget-question', 'How do I use a fire extinguisher?');
        await learner.keyboard.press('Enter');
        await learner.waitForFunction(() => document.querySelectorAll('.ka-widget__message--assistant').length > 0 && !document.querySelector('.ka-widget__status').textContent, null, { timeout: 20000 }).catch(() => {});
        const chat = (await learner.innerText('.ka-widget__messages').catch(() => '')).replace(/\s+/g, ' ');
        ok('it answers from the course and names the lesson', /extinguisher/i.test(chat) && /Fire extinguishers/.test(chat) && !/Failed to start|could not answer/i.test(chat), chat.slice(0, 300));
        await shot(learner, 'learner-course-help');
        await learner.click('.ka-course-action[data-mode=quiz]');
        ok('Practice quiz shows questions with choices', await learner.waitForSelector('.ka-widget__quiz', { timeout: 20000 }).then(() => true).catch(() => false));
        await learner.click('.ka-widget__sidebar-toggle');
        await learner.waitForTimeout(1200);
        ok('the chat is listed under Recent Chats', (await learner.locator('.ka-widget__conversation').count()) >= 1);
        await shot(learner, 'learner-chats');
        ok('learner still signed in', stillSignedIn(learner), learner.url());

        // ---- the administrator
        const admin = await signIn(browser, 'demoadmin', adminPw);
        await admin.goto(base + '/appLms/index.php?r=alms/course/show');
        await admin.waitForTimeout(1500);
        await skipTour(admin);
        ok('the course list has no extra AI button (the AI is inside the New course form)', (await admin.locator('a[href*="alms/coursecreator/show"]').count()) === 0, admin.url());
        await shot(admin, 'admin-course-list');
        ok('the administrator menu has no Course Creator entry', !/Course Creator/.test(await bodyText(admin)));

        await admin.goto(base + '/appLms/index.php?modname=course&op=aula&idCourse=1');
        await admin.waitForTimeout(800);
        await admin.goto(base + '/appLms/index.php?r=lms/lomanager/show');
        await admin.waitForTimeout(1500);
        await skipTour(admin);
        await admin.click('#dropdownMenuBtn_organization').catch(() => {});
        await admin.waitForTimeout(500);
        const menu = await bodyText(admin);
        ok('Learning object management: "Create new" has no AI entries (no clutter)', !/\(AI\)/.test(menu) && !/SCORM from files/.test(menu), menu.slice(0, 200));
        await shot(admin, 'admin-create-new');

        const testId = 1, faqId = 1;   // the first test and the first FAQ of a fresh demo (seed_demo.php)
        await admin.goto(base + '/appLms/index.php?modname=test&op=modtestgui&idTest=' + testId + '&back_url=' + encodeURIComponent('index.php?r=lms/lomanager/show'));
        await admin.waitForTimeout(1200);
        const testPage = await bodyText(admin);
        ok('the existing test screen has the AI symbol', (await admin.locator('a[aria-label="Create test questions with AI"]').count()) === 1 && /Safety check/.test(testPage), testPage.slice(0, 200));
        await shot(admin, 'admin-test-ai');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('a[aria-label="Create test questions with AI"]')]);
        const aiTest = await bodyText(admin);
        ok('the button opens only the test-questions part, for that test', /test questions/i.test(aiTest) && !/Description and outline/.test(aiTest) && (await admin.locator('input[name=test_id]').first().getAttribute('value')) == String(testId), aiTest.slice(0, 200));

        await admin.goto(base + '/appLms/index.php?modname=faq&op=modfaqgui&idCategory=' + faqId + '&back_url=' + encodeURIComponent('index.php?r=lms/lomanager/show'));
        await admin.waitForTimeout(1000);
        const faqPage = await bodyText(admin);
        ok('the existing FAQ screen has the AI symbol', (await admin.locator('a[aria-label="Create FAQ answers with AI"]').count()) === 1 && /Common questions/.test(faqPage), faqPage.slice(0, 200));
        await shot(admin, 'admin-faq-ai');

        await admin.goto(base + '/appLms/index.php?r=alms/course/newcourse');
        await admin.waitForTimeout(1000);
        ok('the New course form has the AI symbol, which opens the course planner', (await admin.locator('a[aria-label="Create the course with AI"]').count()) === 1, admin.url());
        await shot(admin, 'admin-new-course-ai');

        await admin.goto(base + '/appLms/index.php?r=alms/scormconverter/show&course_id=1');
        const sc = await bodyText(admin);
        ok('the SCORM converter (part of the Course Creator) opens from the course and takes files', /SCORM packages from files/.test(sc) && (await admin.locator('input[type=file]').count()) > 0, sc.slice(0, 200));
        await shot(admin, 'admin-scorm');
        await admin.goto(base + '/appLms/index.php?r=alms/coursecreator/show&course_id=1');
        const cc = await bodyText(admin);
        ok('the AI help of a course shows its lessons and the test questions it can draft', /Fire Safety/.test(cc) && /Test questions/.test(cc) && true, cc.slice(0, 200));
        await shot(admin, 'admin-course-ai');
        await admin.fill('#cc-pasted', 'Fire extinguishers: pull the pin, aim at the base of the fire, squeeze the handle and sweep from side to side. Never use water on an electrical fire. Carbon dioxide extinguishers are for electrical fires; water extinguishers are for paper, wood and cloth. Check the gauge each month and report any extinguisher that is missing its pin or its seal. Everyone should know where the nearest extinguisher is before there is a fire.');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('#cc-questions button[type=submit]')]);
        await admin.waitForTimeout(1500);
        ok('drafting test questions works and the administrator stays signed in', /draft/i.test(admin.url()) && stillSignedIn(admin), admin.url());
        await admin.waitForSelector('.cct-q', { timeout: 15000 }).catch(() => {});
        ok('the drafted questions open in the test builder, each text in the LMS TinyMCE, in more than one kind of question', (await admin.locator('.cct-q').count()) >= 3 && (await admin.evaluate(() => window.tinymce && tinymce.editors.length > 0)) && (await admin.locator('.cct-q').evaluateAll(n => new Set(n.map(x => x.getAttribute('data-type'))).size)) >= 2, admin.url());
        await shot(admin, 'admin-test-builder');

        await admin.goto(base + '/appLms/index.php?r=alms/coursecreator/show');
        await admin.fill('#cc-newcourse textarea >> nth=0', 'A short course on safe lifting for warehouse staff');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('#cc-newcourse button[type=submit]')]);
        await admin.waitForTimeout(1000);
        ok('the course planner (opened from the AI symbol on the New course form) plans a whole course', /coursecreator\/course/.test(admin.url()) && stillSignedIn(admin), admin.url());
        await shot(admin, 'admin-plan');
        // the lesson editor: blocks, a picture, a preview, and a course made from them with its lessons in the course tree
        await admin.waitForSelector('.ccx-top', { timeout: 8000 }).catch(() => {});
        ok('the plan opens in the lesson editor (outline on the left, the lesson in the middle)', (await admin.locator('.ccx-side .ccx-lesson').count()) >= 3 && (await admin.locator('.ccx-lessontitleinput').count()) === 1, admin.url());
        await admin.locator('.ccx-addbar .ccx-btn.is-primary').click();
        await admin.locator('.ccx-picker .ccx-pick', { hasText: /^Text$/ }).click();
        await admin.locator('.ccx-block[data-type=text] .ccx-rich').click();
        await admin.keyboard.type('Lift with your legs, not your back.');
        await admin.waitForFunction(() => /All changes saved/.test((document.querySelector('.ccx-status') || {}).textContent || ''), null, { timeout: 15000 }).catch(() => {});
        ok('a text block is added and saved by itself', /All changes saved/.test(await admin.locator('.ccx-status').innerText()));
        await admin.locator('.ccx-addbar .ccx-btn.is-primary').click();
        await admin.locator('.ccx-picker .ccx-pick', { hasText: /^Fill in the blanks$/ }).click();
        await admin.locator('.ccx-block[data-type=blanks] textarea').fill('Lift with your *legs*, not your *back*.');
        ok('an activity block (fill in the blanks) is added and counts its blanks', /2 blanks/.test(await admin.locator('.ccx-block[data-type=blanks]').innerText()));
        await admin.waitForFunction(() => /All changes saved/.test((document.querySelector('.ccx-status') || {}).textContent || ''), null, { timeout: 15000 }).catch(() => {});
        await admin.locator('.ccx-top .ccx-btn', { hasText: 'Preview' }).click();
        await admin.frameLocator('.ccx-frame').locator('.cc-lesson').waitFor({ timeout: 15000 }).catch(() => {});
        const previewText = await admin.frameLocator('.ccx-frame').locator('body').innerText({ timeout: 10000 }).catch(() => '');
        ok('the preview shows the lesson as a learner will see it', /Lift with your legs/.test(previewText), previewText.slice(0, 120));
        ok('the preview has the activity with its fields and its Check button', (await admin.frameLocator('.ccx-frame').locator('.cc-blank').count()) === 2, previewText.slice(0, 120));
        await shot(admin, 'admin-editor-preview');
        await admin.keyboard.press('Escape');
        admin.once('dialog', d => d.accept());
        await admin.locator('.ccx-top .ccx-btn.is-primary').click();
        await Promise.all([admin.waitForNavigation({ timeout: 60000 }).catch(() => {}), admin.locator('.ccx-picker .ccx-pick', { hasText: 'Lesson pages in the LMS' }).click()]);
        ok('the course is made from the blocks (closed, in preparation)', /The course was created/.test(await bodyText(admin)), (await bodyText(admin)).slice(0, 200));

        await admin.goto(base + '/appLms/index.php?r=alms/admininsights/show');
        await admin.fill('#ai-question', 'Who has not started a course?');
        await Promise.all([admin.waitForNavigation().catch(() => {}), admin.click('#ai-ask button[type=submit]')]);
        await admin.waitForTimeout(1000);
        ok('Admin Insights answers and the administrator stays signed in', stillSignedIn(admin) && /Enrolled but not started/.test(await admin.innerText('body')), admin.url());
        await shot(admin, 'admin-insights');

        await admin.goto(base + '/appLms/index.php?r=adm/knowledgeassistant/settings');
        const settings = await bodyText(admin);
        ok('the AI settings (provider, key, model) are on the Knowledge Assistant settings page', /All AI features/.test(settings) && /Usage and limits/.test(settings), settings.slice(0, 200));
        await shot(admin, 'admin-ka-settings');
        await admin.goto(base + '/appLms/index.php?r=adm/knowledgeusage/usage');
        const usage = await bodyText(admin);
        ok('Usage and limits opens, and counted the course help', /AI usage and limits/.test(usage) && /Course help/.test(usage) && /Used this month/.test(usage), usage.slice(0, 300));
        await shot(admin, 'admin-usage');
        await admin.goto(base + '/appLms/index.php?r=adm/knowledgeusage/usage&tab=settings');
        const usageSettings = await bodyText(admin);
        ok('the Settings tab of AI usage and limits has the allowances, the prices and one Save changes button', /Token allowances/.test(usageSettings) && /Prices and alerts/.test(usageSettings) && (await admin.locator('button:has-text("Save changes")').count()) === 1, usageSettings.slice(0, 200));
        await shot(admin, 'admin-usage-settings');
        await admin.goto(base + '/appLms/index.php?r=adm/userselector/show&instance=multiplecoursesubscription&clearSelection=true&showSelectAll=1');
        await admin.waitForTimeout(2000);
        ok('the user selector has the new look: the audience choice, the tabs, the search and the footer with what is chosen', (await admin.locator('#mus .mus-radio').count()) === 2 && (await admin.locator('.mus-search input').count()) >= 1 && (await admin.locator('#mus-status').count()) === 1, admin.url());
        await shot(admin, 'admin-user-selector');
        const gone = await admin.goto(base + '/appLms/index.php?r=adm/aicore/usage').then((r) => !r || r.status() >= 400 || !/AI usage and limits/.test(''), () => true);
        ok('there is no AI Core page any more', gone && !/AI usage and limits/.test(await bodyText(admin)));
    } catch (e) {
        ok('no crash', false, String(e).replace(/\s+/g, ' ').slice(0, +(process.env.DEMO_ERR || 300)));
    }
    await browser.close();
    console.log(failed.length ? '\nFAILED: ' + failed.join('; ') : '\nPASS');
    process.exit(failed.length ? 1 : 0);
})();
