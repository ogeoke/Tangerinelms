<?php
// Usage (DB_* set): php run_ai_repositories.php
require __DIR__ . '/harness.php';

use Plugin\KnowledgeAssistant\Core\Embedding\EmbeddingStore;
use Plugin\KnowledgeAssistant\Core\Limit\RateLimiter;
use Plugin\KnowledgeAssistant\Core\Usage\UsageMeter;
use Plugin\KnowledgeAssistant\Course\Assessment\AssessmentRepository;
use Plugin\KnowledgeAssistant\Course\Content\CourseAccess;
use Plugin\KnowledgeAssistant\Course\Index\CourseIndexRepository;
use Plugin\CourseCreator\Content\CourseScope;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\KnowledgeAssistant\Analytics\KnowledgeAssistantDashboardService;
use Plugin\KnowledgeAssistant\Conversation\KnowledgeChatRateLimiter;
use Plugin\KnowledgeAssistant\Learner\LearnerDataProvider;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatChunkRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatConversationRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEmbeddingRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatEventRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeChatMessageRepository;
use Plugin\KnowledgeAssistant\Repository\KnowledgeUnansweredQuestionRepository;

wipe();
foreach (['aicore_embeddings', 'aicore_rate_limits', 'aicore_usage', 'knowledge_course_chunks', 'knowledge_course_index', 'coursecreator_drafts', 'knowledge_chat_messages', 'knowledge_chat_conversations',
    'knowledge_chat_chunks', 'knowledge_chat_unanswered', 'knowledge_chat_events', 'knowledge_items'] as $t) {
    Seed::exec("DELETE FROM $t");
}
$W = ['m' => world('m', null), 'a' => world('a', 1), 'b' => world('b', 2)];
$w = $W['a'];
$hash = fn(string $s) => hash('sha256', $s);

// ================= AiCore =================
set_tenant(null);
check('KnowledgeAssistant', 'RateLimiter allows up to the maximum, then refuses, per user', function () {
    $l = new RateLimiter('cloudtest');
    $a = [$l->consume(7001, 3, 60), $l->consume(7001, 3, 60), $l->consume(7001, 3, 60), $l->consume(7001, 3, 60)];
    $other = $l->consume(7002, 3, 60);

    return $a === [true, true, true, false] && $other === true ? true : json_encode([$a, $other]);
});
check('KnowledgeAssistant', 'UsageMeter records and sums the month, per tenant', function () {
    set_tenant(1);
    $m = new UsageMeter();
    $m->record('courseassistant', 'chat', 100);
    $m->record('courseassistant', 'chat', 50);
    $t1 = $m->monthTokens();
    set_tenant(2);
    $t2 = (new UsageMeter())->monthTokens();
    set_tenant(null);
    $main = (new UsageMeter())->monthTokens();

    return $t1 === 150 && $t2 === 0 && $main === 0 ? true : json_encode([$t1, $t2, $main]);
});
check('KnowledgeAssistant', 'UsageMeter assertWithinLimit runs', function () {
    set_tenant(1);
    (new UsageMeter())->assertWithinLimit();

    return true;
});
check('KnowledgeAssistant', 'EmbeddingStore store / vectors / purge', function () use ($hash) {
    $s = new EmbeddingStore();
    $h1 = $hash('one');
    $h2 = $hash('two');
    $ok = $s->store($h1, 'test-model', 3, 'AAA') && $s->store($h1, 'test-model', 3, 'AAA') && $s->store($h2, 'old-model', 3, 'BBB');
    $v = $s->vectors([$h1, $h2], 'test-model', 3);
    $s->purgeOtherModels('test-model', 3);
    $after = $s->vectors([$h2], 'old-model', 3);

    return $ok && array_keys($v) === [$h1] && $after === [] ? true : json_encode([$ok, array_keys($v), $after]);
});

// ================= KnowledgeAssistant =================
$item = Seed::insert('knowledge_items', ['slug' => 'cloud-test-item', 'title' => 'Invented policy', 'type' => 'article', 'status' => 'published', 'is_featured' => 0]);
$conv = new KnowledgeChatConversationRepository();
$msgs = new KnowledgeChatMessageRepository();
$cid = 0;
$U1 = $w['R'];
$U2 = $w['l1'];
check('KnowledgeAssistant', 'conversation create / owned / find / list / count', function () use ($conv, &$cid, $U1, $U2) {
    $cid = $conv->create($U1, 'My question');
    $own = $conv->owned($cid, $U1);
    $foreign = $conv->owned($cid, $U2);
    $lst = $conv->listForUser($U1);
    $act = $conv->listActiveForUser($U1, 10);
    $paged = $conv->listActiveForUserPaged($U1, 10, 0);
    $cnt = $conv->countActiveForUser($U1);
    $found = $conv->find($cid);
    $admin = $conv->listForAdministration(50);

    return $cid > 0 && $own && !$foreign && count($lst) === 1 && count($act) === 1 && count($paged) === 1 && $cnt === 1 && $found && $admin ? true
        : json_encode([$cid, (bool)$own, (bool)$foreign, count($lst), $cnt]);
});
check('KnowledgeAssistant', 'conversation rename / archive / restore change only the owner\'s own', function () use ($conv, &$cid, $U1, $U2) {
    $conv->renameOwned($cid, $U2, 'stolen');
    $conv->archiveOwned($cid, $U2);
    $kept = $conv->find($cid);
    if ($kept['title'] === 'stolen' || $kept['archived_at'] !== null) {
        return 'another learner changed the conversation';
    }
    $r2 = $conv->renameOwned($cid, $U1, 'Renamed');
    $conv->touch($cid);
    $conv->updateTitle($cid, 'Renamed again');
    $a2 = $conv->archiveOwned($cid, $U1);
    $arch = $conv->listArchivedForUser($U1, 10);
    $archPaged = $conv->listArchivedForUserPaged($U1, 10, 0);
    $archCount = $conv->countArchivedForUser($U1);
    $own = $conv->ownedActive($cid, $U1);
    $conv->restoreOwned($cid, $U2);
    $stillArchived = $conv->find($cid)['archived_at'] !== null;
    $r4 = $conv->restoreOwned($cid, $U1);
    $adm = $conv->archive($cid, 1);
    $adm2 = $conv->restore($cid);
    $final = $conv->find($cid);

    return $r2 && $a2 && count($arch) === 1 && count($archPaged) === 1 && $archCount === 1 && $own === null && $stillArchived && $r4 && $adm && $adm2 && $final['title'] === 'Renamed' && $final['archived_at'] === null ? true
        : json_encode([$r2, $a2, count($arch), $archCount, $own, $stillArchived, $r4, $adm, $adm2, $final['title'], $final['archived_at']]);
});
check('KnowledgeAssistant', 'conversation: renameOwned for someone else\'s conversation', function () use ($conv, &$cid, $U2) {
    return $conv->renameOwned($cid, $U2, 'x') === false ? true : ['note' => 'returns true although it changed nothing (the UPDATE is limited to the owner, so the data is safe; only the return value is misleading)'];
});
check('KnowledgeAssistant', 'messages add / list / find / history / administration', function () use ($msgs, &$cid) {
    $m1 = $msgs->add($cid, 'user', 'How do I reset my password?');
    $m2 = $msgs->add($cid, 'assistant', 'Use the link on the login page.', [['id' => 1, 'title' => 'x']], 42, 'answered');
    $list = $msgs->list($cid);
    $one = $msgs->find($m2);
    $hist = $msgs->history($cid, 5);
    $adm = $msgs->listForAdministration($cid);

    return $m1 > 0 && $m2 > $m1 && count($list) === 2 && $one && count($hist) === 2 && count($adm) === 2 ? true : json_encode([$m1, $m2, count($list), count($hist), count($adm)]);
});
$chunks = new KnowledgeChatChunkRepository();
check('KnowledgeAssistant', 'chunks replace / count / stats / diagnostics / faq / follow-up / remove', function () use ($chunks, $item) {
    $ok = $chunks->replaceItem($item, [
        ['chunk_type' => 'body', 'title' => 'Invented policy', 'content' => 'Passwords can be reset on the login page.', 'sort_order' => 0],
        ['chunk_type' => 'faq', 'title' => 'How do I reset my password?', 'content' => 'Use the reset link.', 'sort_order' => 1, 'faq_item_id' => 5],
    ]);
    $n = $chunks->countForItem($item);
    $st = $chunks->stats();
    $dg = $chunks->diagnostics(10);
    $faq = $chunks->faqQuestionsForItems([$item], 5);
    $fu = $chunks->followUpCandidatesForItem($item, 5);
    $ok2 = $chunks->replaceItem($item, [['chunk_type' => 'body', 'title' => 'Invented policy', 'content' => 'Passwords can be reset on the login page.', 'sort_order' => 0]]);
    $n2 = $chunks->countForItem($item);

    return $ok && $n === 2 && $st['chunks'] === 2 && $dg && count($faq) === 1 && count($fu) === 1 && $ok2 && $n2 === 1 ? true : json_encode([$ok, $n, $st, count($faq), count($fu), $ok2, $n2]);
});
$emb = new KnowledgeChatEmbeddingRepository();
check('KnowledgeAssistant', 'embeddings missing / store / stats / candidates / chunks / purge', function () use ($emb, $chunks, $item) {
    $miss = $emb->missing('m1', 3, 10);
    $ok = $emb->store($miss[0]['content_hash'] ?? str_repeat('a', 64), 'm1', 3, 'VEC');
    $miss2 = $emb->missing('m1', 3, 10);
    $st = $emb->stats('m1', 3);
    $cand = $emb->candidates('m1', 3, "ki.status = 'published'", 10);
    $ch = $emb->chunks(array_column($cand, 'id'));
    $emb->purge('m1', 3);

    return count($miss) === 1 && $ok && count($miss2) === 0 && $st['embedded'] === 1 && count($cand) === 1 && count($ch) === 1 ? true : json_encode([count($miss), $ok, count($miss2), $st, count($cand), count($ch)]);
});
check('KnowledgeAssistant', 'events recordMaintenance', function () {
    return (new KnowledgeChatEventRepository())->recordMaintenance('reindex', 1, ['items' => 1]) ? true : 'not recorded';
});
$un = new KnowledgeUnansweredQuestionRepository();
$uid = 0;
check('KnowledgeAssistant', 'unanswered record / list / paged / count / find', function () use ($un, $item, &$uid) {
    $un->record('how to export a report', 'How to export a report?', 'low', null, null);
    $un->record('how to export a report', 'How to export a report?', 'low', $item, 1.5);
    $un->record('where is my certificate', 'Where is my certificate?', 'low', null, null);
    $list = $un->list([], 50);
    $page = $un->getPaginatedUnansweredQuestions([], 1, 10);
    $cnt = $un->countUnansweredQuestions([]);
    $uid = (int)($list[0]['id'] ?? 0);
    $one = $un->find($uid);
    $f = $un->list(['status' => 'open'], 10);
    $cf = $un->countUnansweredQuestions(['status' => 'open']);

    return count($list) === 2 && $cnt === 2 && $one && $f && $cf === 2 ? true : json_encode([count($list), $cnt, (bool)$one, count($f), $cf, $page]);
});
check('KnowledgeAssistant', 'unanswered link / resolve / unlink / repair / status', function () use ($un, $item, &$uid) {
    $a = $un->linkForReview($uid, $item);
    $b = $un->resolveWithKnowledge($uid, $item, 1);
    $c = $un->resolveLinkedPublished($item, 1);
    $d = $un->unlinkDeletedKnowledge($item);
    $e = $un->repairStaleKnowledgeLinks();
    $f = $un->updateStatus($uid, 'open');

    return $a !== null && $f !== null ? true : json_encode([$a, $b, $c, $d, $e, $f]);
});
check('KnowledgeAssistant', 'chunk removeItem / clear', function () use ($chunks, $item) {
    return $chunks->removeItem($item) && $chunks->clear() ? true : 'failed';
});
check('KnowledgeAssistant', 'dashboard getDashboard', function () {
    $d = (new KnowledgeAssistantDashboardService())->getDashboard();

    return is_array($d) && $d ? true : 'empty';
});
check('KnowledgeAssistant', 'rate limiter consume', function () {
    $l = new KnowledgeChatRateLimiter();
    $r = [$l->consume(7101, 2, 60), $l->consume(7101, 2, 60), $l->consume(7101, 2, 60)];

    return $r === [true, true, false] ? true : json_encode($r);
});
set_tenant(null);
set_user($W['m']['R'], ADMIN_GROUP_USER);
check('KnowledgeAssistant', 'retriever search (needs the Knowledge Repository plugin)', function () use ($chunks, $item) {
    $chunks->replaceItem($item, [['chunk_type' => 'body', 'title' => 'Invented policy', 'content' => 'Passwords can be reset on the login page.', 'sort_order' => 0],
        ['chunk_type' => 'faq', 'title' => 'How do I reset my password?', 'content' => 'Use the reset link.', 'sort_order' => 1]]);
    $found = (new \Plugin\KnowledgeAssistant\Retrieval\DatabaseKnowledgeRetriever())->search('reset password', 5001, 5);

    return is_array($found) && count($found) >= 1 && $found[0]['title'] !== '' ? true : 'found ' . count($found);
});
check('KnowledgeAssistant', 'chat suggestions (needs the Knowledge Repository plugin)', function () {
    $s = (new \Plugin\KnowledgeAssistant\Suggestion\KnowledgeChatSuggestionService())->getSuggestions(5001, 5);

    return is_array($s) ? true : 'not an array';
});
foreach (['main site' => [null, 'm'], 'tenant 1' => [1, 'a'], 'tenant 2' => [2, 'b']] as $label => [$tenant, $p]) {
    $x = $W[$p];
    set_tenant($tenant);
    check('KnowledgeAssistant', "learner snapshot is the learner's own ($label)", function () use ($x, $p) {
        $s = (new LearnerDataProvider())->snapshot($x['R'], TODAY);
        $ids = array_column($s['courses'] ?? [], 'id');
        sort($ids);
        // R has rh (started) and rB (not started) as an elearning course with status 2 (open)
        $want = [$x['rh'], $x['rB']];
        sort($want);

        return $ids === $want ? true : 'courses ' . json_encode($ids) . ' want ' . json_encode($want);
    });
    check('KnowledgeAssistant', "learner snapshot of a user with no enrolments is empty ($label)", function () use ($x) {
        $s = (new LearnerDataProvider())->snapshot($x['l6'], TODAY);

        return ($s['courses'] ?? []) === [] ? true : json_encode($s['courses']);
    });
}

// ================= CourseAssistant =================
set_tenant(1);
$idx = new CourseIndexRepository();
check('CourseAssistant', 'index replace / state / chunks / missingEmbeddings / vectors', function () use ($idx, $w, $hash) {
    $idx->replace($w['c1'], 1, sha1('sig-1'), ['title' => 'x'], [
        ['source_id' => 1, 'source_title' => 'Lesson 1', 'source_type' => 'html', 'title' => 'Intro', 'content' => 'Welcome to the invented course.', 'sort_order' => 0],
        ['source_id' => 1, 'source_title' => 'Lesson 1', 'source_type' => 'html', 'title' => 'Part 2', 'content' => 'More invented text.', 'sort_order' => 1],
    ]);
    $state = $idx->state($w['c1']);
    $chunks = $idx->chunks($w['c1']);
    $miss = $idx->missingEmbeddings($w['c1'], 'mx', 3, 10);
    (new EmbeddingStore())->store($chunks[0]['content_hash'], 'mx', 3, 'VV');
    $vec = $idx->vectors($w['c1'], 'mx', 3);
    $miss2 = $idx->missingEmbeddings($w['c1'], 'mx', 3, 10);

    return $state && $state['signature'] === sha1('sig-1') && count($chunks) === 2 && count($miss) === 2 && count($vec) === 1 && count($miss2) === 1 ? true
        : json_encode([(bool)$state, count($chunks), count($miss), count($vec), count($miss2)]);
});
check('CourseAssistant', 'index of tenant 1 is not visible to tenant 2 or the main site', function () use ($idx, $w) {
    set_tenant(2);
    $t2 = [(new CourseIndexRepository())->state($w['c1']), (new CourseIndexRepository())->chunks($w['c1'])];
    set_tenant(null);
    $main = [(new CourseIndexRepository())->state($w['c1']), (new CourseIndexRepository())->chunks($w['c1'])];
    set_tenant(1);

    return $t2[0] === null && $t2[1] === [] && $main[0] === null && $main[1] === [] ? true : 'visible: ' . json_encode([$t2[0] !== null, count($t2[1]), $main[0] !== null, count($main[1])]);
});
check('CourseAssistant', 'assessment questions / attempt in progress', function () use ($w) {
    $r = new AssessmentRepository();
    $q = $r->testQuestions($w['c1']);
    $a = $r->attemptInProgress($w['R'], $w['c1'], 24);

    return is_array($q) && $a === false ? true : json_encode([$q, $a]);
});
foreach (['main site' => [null, 'm'], 'tenant 1' => [1, 'a'], 'tenant 2' => [2, 'b']] as $label => [$tenant, $p]) {
    $x = $W[$p];
    set_tenant($tenant);
    check('CourseAssistant', "CourseAccess: enrolled yes, not enrolled no, other site no ($label)", function () use ($x, $W, $p) {
        $acc = new CourseAccess();
        $yes = $acc->course($x['R'], $x['rh']);
        $no = $acc->course($x['R'], $x['rA']);
        foreach ($W as $q => $o) {
            if ($q !== $p && $acc->course($o['R'], $o['rh']) !== null) {
                return "reaches a course of site $q";
            }
        }

        return $yes && (int)$yes['idCourse'] === $x['rh'] && $no === null ? true : json_encode([$yes, $no]);
    });
}

// ================= CourseCreator =================
$drafts = new DraftRepository();
$did = 0;
set_tenant(1);
check('CourseCreator', 'draft save / find / forCourse / openCourseDrafts / setCourse / setStatus / updateContent', function () use ($drafts, $w, &$did) {
    $did = $drafts->save($w['c1'], DraftRepository::KIND_OUTLINE, $w['adm'], ['title' => 'Invented outline', 'modules' => [1, 2]], [['src' => 'x']]);
    $one = $drafts->find($did);
    $for = $drafts->forCourse($w['c1']);
    $open = $drafts->openCourseDrafts($w['adm']);
    $a = $drafts->setCourse($did, $w['c2']);
    $b = $drafts->setStatus($did, DraftRepository::STATUS_USED);
    $c = $drafts->updateContent($did, ['title' => 'Changed']);
    $after = $drafts->find($did);

    return $did > 0 && $one && $one['content']['title'] === 'Invented outline' && $for && $a && $b && $c && $after && $after['content']['title'] === 'Changed' && (int)$after['course_id'] === $w['c2'] ? true
        : json_encode([$did, (bool)$one, count($for), count($open), $a, $b, $c, $after]);
});
check('CourseCreator', 'drafts of tenant 1 are not visible or changeable by tenant 2 or the main site', function () use ($did, $w) {
    set_tenant(2);
    $r2 = [(new DraftRepository())->find($did), (new DraftRepository())->forCourse($w['c2'])];
    (new DraftRepository())->setStatus($did, 'discarded');
    (new DraftRepository())->updateContent($did, ['title' => 'hijacked']);
    (new DraftRepository())->setCourse($did, 99999);
    set_tenant(null);
    $r0 = [(new DraftRepository())->find($did), (new DraftRepository())->forCourse($w['c2'])];
    (new DraftRepository())->setStatus($did, 'discarded');
    set_tenant(1);
    $still = (new DraftRepository())->find($did);

    return $r2[0] === null && $r2[1] === [] && $r0[0] === null && $r0[1] === [] && $still && $still['status'] === 'used' && $still['content']['title'] === 'Changed' && $still['course_id'] === $w['c2'] ? true
        : json_encode([$r2[0] !== null, count($r2[1]), $r0[0] !== null, count($r0[1]), $still['status'] ?? null]);
});
check('CourseCreator', 'draft: setStatus on another tenant\'s draft', function () use ($did) {
    set_tenant(2);
    $r = (new DraftRepository())->setStatus($did, 'used');
    set_tenant(1);

    return $r === false ? true : ['note' => 'returns true although it changed nothing (limited to the tenant, so the data is safe; only the return value is misleading)'];
});
foreach (['tenant 1' => [1, 'a'], 'main site' => [null, 'm']] as $label => [$tenant, $p]) {
    $x = $W[$p];
    set_tenant($tenant);
    check('CourseCreator', "CourseScope: god sees the site's courses, a limited administrator only theirs ($label)", function () use ($x, $W, $p) {
        set_user($x['god'], ADMIN_GROUP_GODADMIN);
        $all = array_column((new CourseScope())->courses(500), 'id');
        foreach ($W as $q => $o) {
            if ($q !== $p && array_intersect($all, [$o['c1'], $o['c2'], $o['c3']])) {
                return "god sees courses of site $q";
            }
        }
        if (!in_array($x['c3'], $all, true)) {
            return 'god does not see c3';
        }
        set_user($x['adm'], ADMIN_GROUP_ADMIN);
        $mine = array_column((new CourseScope())->courses(500), 'id');
        sort($mine);
        $want = [$x['c1'], $x['c2'], $x['c5']];
        sort($want);
        $own = (new CourseScope())->course($x['c1']);
        $notOwn = (new CourseScope())->course($x['c3']);

        return $mine === $want && $own && $notOwn === null ? true : json_encode([$mine, $want, (bool)$own, $notOwn]);
    });
    check('CourseCreator', "CourseScope: administrator with no courses assigned gets nothing, without an SQL error ($label)", function () {
        $zero = mkuser('zero' . mt_rand(1000, 9999), null);
        set_user($zero, ADMIN_GROUP_ADMIN);

        return (new CourseScope())->courses(50) === [] ? true : 'not empty';
    });
}
finish(__DIR__ . '/out/ai_' . getDatabaseDriver() . '.json');
