<?php
// Usage: php tests/Profile/cards.php
// Tests the building blocks of the profile page and the Skills & Career card (no database: the SQL layer is faked).

namespace FormaLms\lib\Helpers {
    // HelperTool stands in for the real one (it needs the database): a code becomes "Name of <code>"
    class HelperTool
    {
        public static function getItemDesc($code, $type) { return 'Name of ' . $code; }
    }
}

namespace {
    class FakeResult { public $rows; public function __construct(array $r) { $this->rows = $r; } }
    class Form { public static function getAuthenticRequest($id) { return '<input type="hidden" name="authentic_request" value="t">'; } }

    $GLOBALS['skills'] = [];
    $GLOBALS['pref'] = [];
    $GLOBALS['consent'] = false;
    function sql_query($q)
    {
        if (strpos($q, 'FROM core_user_skill') !== false) { return new FakeResult($GLOBALS['skills']); }
        if (strpos($q, 'FROM core_user_career_pref') !== false) { return new FakeResult($GLOBALS['pref'] ? [$GLOBALS['pref']] : []); }
        if (strpos($q, 'FROM core_user_cv_consent') !== false) { return new FakeResult($GLOBALS['consent'] ? [['1' => 1]] : []); }
        return true;
    }
    function sql_num_rows($r) { return count($r->rows); }
    function sql_fetch_assoc($r) { return array_shift($r->rows) ?: false; }

    require_once __DIR__ . '/../../lib/Helpers/ProfileCards.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportService.php';
    require_once __DIR__ . '/../../lib/CvImport/CvImportView.php';

    use FormaLms\lib\CvImport\CvImportView;
    use FormaLms\lib\Helpers\ProfileCards as P;

    $fail = 0;
    $check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };
    $url = function ($action) { return 'index.php?r=lms/profile/show&ap=' . $action; };
    $skill = function ($name, $level, $develop = false) { return ['skill_name' => $name, 'skill_level' => $level, 'want_to_develop' => $develop ? 1 : 0]; };

    // ---- the building blocks ------------------------------------------------------------------------------------------
    $check(P::text('') === '<span class="pf-muted">&mdash;</span>' && P::text('   ') === P::text('') && P::text(null) === P::text(''), 'an empty value shows a muted dash');
    $check(P::text('<b>x</b> & "y"') === '&lt;b&gt;x&lt;/b&gt; &amp; &quot;y&quot;', 'text is escaped');
    $check(P::text('0') === '0', 'a "0" is a value, not empty');
    $check(P::chips([]) === '<span class="pf-muted">&mdash;</span>' && P::chips(['', '  ']) === P::chips([]), 'no chips: a dash');
    $html = P::chips(['AWS <b>Cert</b>', 'CKA'], 'accent');
    $check(strpos($html, '&lt;b&gt;') !== false && strpos($html, '<b>') === false && substr_count($html, 'pf-chip pf-chip--accent') === 2, 'chips are escaped, one per item, accent when asked');
    $check(substr_count(P::chips(['a', 'b']), 'class="pf-chip"') === 2, 'plain chips by default');
    $check(P::splitList('Dancing, reading;  Chess , , dancing') === ['Dancing', 'reading', 'Chess'], 'a list is split on commas and semicolons, trimmed, without empties or repeats');
    $check(P::splitList('AWS Certified Architect; Certified Kubernetes Administrator (CKA)', ';') === ['AWS Certified Architect', 'Certified Kubernetes Administrator (CKA)'], 'splitting on ; only keeps commas inside a name');
    $check(P::splitList('') === [] && P::splitList(null) === [], 'nothing to split');
    $check(substr_count(P::dots(3), 'pf-dot on') === 3 && preg_match_all('/class="pf-dot( on)?"/', P::dots(3)) === 5, '3 of 5 level dots are filled');
    $check(substr_count(P::dots(9), 'pf-dot on') === 5 && substr_count(P::dots(-2), 'pf-dot on') === 0, 'dots never go below 0 or above 5');
    $check(strpos(P::bar(42.26), 'width:42.3%') !== false && strpos(P::bar(42.26), 'aria-valuenow="42"') !== false, 'the progress bar shows the percent');
    $check(strpos(P::bar(250), 'width:100%') !== false && strpos(P::bar(-5), 'width:0%') !== false && strpos(P::bar('x'), 'width:0%') !== false, 'a progress bar never leaves 0-100');
    $stat = P::stat('upload', '<i>7</i>', 'Files "x"');
    $check(strpos($stat, 'data-lucide="upload"') !== false && strpos($stat, '&lt;i&gt;7&lt;/i&gt;') !== false && strpos($stat, 'Files &quot;x&quot;') !== false, 'a stat tile has its icon and escapes value and label');
    $row = P::row('mail', 'Email <x>', P::text('a@b.c'));
    $check(strpos($row, 'data-lucide="mail"') !== false && strpos($row, 'Email &lt;x&gt;') !== false && strpos($row, 'a@b.c') !== false, 'a row has the icon, the escaped label and its value');
    $card = P::card('user', 'Title <x>', '<p>body</p>', '<a href="#">Edit</a>', '3 skills');
    $check(strpos($card, 'Title &lt;x&gt;') !== false && strpos($card, '<p>body</p>') !== false && strpos($card, '<a href="#">Edit</a>') !== false && strpos($card, '3 skills') !== false, 'a card shows title, body, actions and subtitle');
    $check(strpos(P::card('user', 'T', 'b'), 'pf-card-actions') === false && strpos(P::card('user', 'T', 'b'), 'pf-card-sub') === false, 'no actions or subtitle: none drawn');
    $check(strpos(P::hidden(), 'Hidden') !== false && strpos(P::hidden(), 'data-lucide="lock"') !== false, 'a hidden value says so, with a lock');
    $css = P::styles();
    $check(strpos($css, '--color-primary') !== false && strpos($css, '--theme-border') !== false && strpos($css, '--theme-surface') !== false, 'the colours come from the theme variables (brand colour, light/dark skin)');
    $check(preg_match('/(?<![,(\w])#[0-9a-fA-F]{3,8}\b/', $css) === 0, 'no colour is hardcoded: a hex colour only appears as the fallback inside var(...)');
    $check(strpos($css, '<script') === false && substr_count($css, '<style>') === 1 && substr_count($css, '</style>') === 1, 'the styles are one style block and no script');

    // ---- the Skills & Career card -------------------------------------------------------------------------------------------
    $GLOBALS['skills'] = [
        $skill('Kafka', 'expert'), $skill('Python', 'advanced'), $skill('React', 'intermediate', true), $skill('Docker', 'intermediate'),
        $skill('Go', 'beginner', true), $skill('COBOL', 'novice'),
    ];
    $GLOBALS['pref'] = ['desired_role' => 'Head of Engineering', 'desired_department' => 'IT', 'learning_goals' => 'Lead a team'];
    $html = CvImportView::profileSection(5, true, $url);

    $check(strpos($html, 'Skills &amp; Career Preferences') !== false || strpos($html, 'Skills & Career Preferences') !== false, 'the card has its title');
    $check(strpos($html, '6 skills') !== false && strpos($html, '2 to develop') !== false, 'the subtitle counts the skills and the ones to develop');
    $pos = function ($needle) use ($html) { return strpos($html, $needle); };
    $check($pos('>Expert<') < $pos('>Advanced<') && $pos('>Advanced<') < $pos('>Intermediate<') && $pos('>Intermediate<') < $pos('>Beginner<') && $pos('>Beginner<') < $pos('>Novice<'), 'skills are grouped by level, highest first');
    $check($pos('>Kafka') > $pos('>Expert<') && $pos('>Kafka') < $pos('>Advanced<'), 'a skill sits under its own level');
    $check(preg_match('/pf-level-name"><span class="pf-dots"[^>]*>(?:<span class="pf-dot on"><\/span>){5}<\/span><span>Expert/', $html) === 1, 'Expert shows 5 filled dots');
    $check(preg_match('/pf-level-name"><span class="pf-dots"[^>]*><span class="pf-dot on"><\/span>(?:<span class="pf-dot"><\/span>){4}<\/span><span>Novice/', $html) === 1, 'Novice shows 1 filled dot');
    $check(strpos($html, 'pf-chip pf-chip--accent" title="You want to develop this skill">React') !== false
        && strpos($html, 'pf-chip pf-chip--accent" title="You want to develop this skill">Go') !== false
        && strpos($html, 'class="pf-chip">Docker') !== false && strpos($html, 'class="pf-chip">Kafka') !== false, 'in the skill groups a skill to develop is highlighted (with a hint) and the others are plain');
    $check(strpos($html, 'Developing now') !== false && preg_match('/Developing now.*?React.*?Go/s', $html) === 1, 'a "Developing now" panel lists the skills to develop');
    $check(strpos($html, 'Head of Engineering') !== false && strpos($html, 'Name of IT') !== false && strpos($html, 'Lead a team') !== false, 'career preferences are shown, with the department name');
    $check(strpos($html, 'Edit skills') !== false && strpos($html, 'ap=cv_edit') !== false && strpos($html, 'Update from CV') !== false && strpos($html, 'ap=cv_upload') !== false, 'the owner gets Edit skills and Update from CV');
    $check(strpos($html, 'Delete my CV data') !== false && strpos($html, 'ap=cv_delete') !== false && strpos($html, 'authentic_request') !== false, 'the owner can delete the CV data (with the request token)');

    // someone else's profile: no buttons, no delete
    $other = CvImportView::profileSection(5, false, $url);
    $check(strpos($other, 'Edit skills') === false && strpos($other, 'Update from CV') === false && strpos($other, 'Delete my CV data') === false && strpos($other, 'ap=cv_') === false, 'another viewer sees the skills but no buttons');
    $check(strpos($other, 'Kafka') !== false && strpos($other, 'Developing now') !== false, 'and still sees the skills');

    // escaping
    $GLOBALS['skills'] = [$skill('<img src=x onerror=alert(1)>', 'expert', true)];
    $GLOBALS['pref'] = ['desired_role' => '<script>alert(1)</script>', 'desired_department' => '', 'learning_goals' => 'a "b" & c'];
    $html = CvImportView::profileSection(5, true, $url);
    $check(strpos($html, '<img') === false && strpos($html, '<script') === false && strpos($html, '&lt;img') !== false && strpos($html, '&lt;script&gt;') !== false, 'skill names and career text are escaped');
    $check(strpos($html, 'a &quot;b&quot; &amp; c') !== false, 'quotes and ampersands are escaped');

    // an unknown level counts as intermediate
    $GLOBALS['skills'] = [$skill('Odd', 'wizard')];
    $GLOBALS['pref'] = [];
    $html = CvImportView::profileSection(5, true, $url);
    $check(strpos($html, '>Intermediate<') !== false && strpos($html, 'Odd') !== false, 'an unknown level is shown as intermediate');

    // nothing yet
    $GLOBALS['skills'] = [];
    $GLOBALS['pref'] = [];
    $GLOBALS['consent'] = false;
    $mine = CvImportView::profileSection(5, true, $url);
    $check(strpos($mine, 'No skills yet.') !== false && strpos($mine, 'Edit skills') !== false && strpos($mine, 'Upload CV') !== false && strpos($mine, 'Update from CV') === false, 'empty: the owner is told how to add skills and sees Upload CV');
    $check(strpos($mine, 'Delete my CV data') === false, 'nothing to delete yet, so no delete link');
    $check(strpos($mine, 'pf-subtitle') === false && strpos($mine, 'pf-card-sub') === false, 'no subtitle when there are no skills');
    $theirs = CvImportView::profileSection(5, false, $url);
    $check(strpos($theirs, 'No skills yet.') !== false && strpos($theirs, 'Edit skills') === false && strpos($theirs, 'upload your CV') === false, 'empty, seen by someone else: no instructions or buttons');
    $GLOBALS['consent'] = true;
    $check(strpos(CvImportView::profileSection(5, true, $url), 'Delete my CV data') !== false, 'consent given but no skills yet: the owner can still delete the consent record');
    $GLOBALS['pref'] = [];
    $GLOBALS['skills'] = [$skill('X', 'novice')];
    $GLOBALS['consent'] = false;
    $check(substr_count(CvImportView::profileSection(5, true, $url), '1 skill') === 1 && strpos(CvImportView::profileSection(5, true, $url), '1 skills') === false, 'a single skill is "1 skill"');

    echo $fail ? "$fail failure(s)\n" : "all profile card checks passed\n";
    exit($fail ? 1 : 0);
}
