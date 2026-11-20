#!/usr/bin/env python3
"""Generates, from one table spec, so nothing can drift:

  db/{mysqli,mssql}/schema.sql         the canonical, idempotent schema + seeds
  db/{mysqli,mssql}/install.sql        statement-free stubs (see STUB)
  db/{mysqli,mssql}/update.sql         (identical to install.sql)
  src/Install/CanonicalSchema.php      the same model for SchemaInstaller's checks

Usage: python3 tools/gen-schema.py plugins/Gamification
"""
import sys, os

P = 'learning_gamification_'
NOW = object()

def col(name, typ, null=True, default=None):
    return (name, typ, null, default)

def T(): return col('tenant_id', 'int')
def created(): return col('created_at', 'datetime', False, NOW)
def audit_cols():
    return [col('created_at', 'datetime', False, NOW), col('created_by', 'int'),
            col('updated_at', 'datetime'), col('updated_by', 'int'), col('archived_at', 'datetime'), col('archived_by', 'int')]

# Each table: (short, comment, columns, indexes, fks, extra)
# index: (name, cols, unique, mssql_filter)
# 'tenant_unique': list of (name, cols) -> unique per tenant incl. Enterprise NULL
TABLES = []
def table(short, comment, cols, idx=(), fks=(), tenant_unique=()):
    TABLES.append(dict(short=short, comment=comment, cols=cols, idx=list(idx), fks=list(fks), tu=list(tenant_unique)))

# ---------------------------------------------------------------- configuration
table('settings', 'Per-tenant plugin settings (key/value). Enterprise rows: tenant_id IS NULL.', [
    col('id', 'pk'), T(), col('setting_key', 'str64', False), col('setting_value', 'text'),
    col('updated_at', 'datetime'), col('updated_by', 'int')],
    tenant_unique=[('gmf_settings_key', ['setting_key'])])

table('levels', 'Level ladder, owned by the tenant.', [
    col('id', 'pk'), T(), col('level_number', 'int', False), col('name', 'str100', False),
    col('description', 'str255'), col('min_xp', 'int', False, 0), col('icon', 'str64'), col('tone', 'str16'),
    col('image_path', 'str255'), col('is_active', 'smallint', False, 1), col('sort_order', 'int', False, 0)] + audit_cols(),
    idx=[('gmf_levels_min_xp', ['tenant_id', 'is_active', 'min_xp'], False, None)],
    tenant_unique=[('gmf_levels_number', ['level_number']), ('gmf_levels_threshold', ['min_xp'])])

table('rules', 'Rule engine definitions (WHEN normalised event / IF conditions / THEN actions). active_since: when the rule last became active (UTC); a completion whose original time is earlier (or unknown) is not rewarded. NULL = legacy rule without that cutoff.', [
    col('id', 'pk'), T(), col('name', 'str150', False), col('description', 'str255'),
    col('trigger_event', 'str64', False), col('conditions_json', 'text'), col('actions_json', 'text'),
    col('frequency', 'str32', False, "'repeatable'"), col('max_per_learner', 'int'), col('cooldown_hours', 'int'),
    col('priority', 'int', False, 0), col('status', 'str16', False, "'draft'"),
    col('times_triggered', 'int', False, 0), col('last_triggered_at', 'datetime')] + audit_cols()
    + [col('active_since', 'datetime')],
    idx=[('gmf_rules_trigger', ['tenant_id', 'trigger_event', 'status'], False, None)])

table('badges', 'Badge catalog, owned by the tenant.', [
    col('id', 'pk'), T(), col('name', 'str150', False), col('description', 'str255'), col('icon', 'str64'),
    col('image_path', 'str255'), col('category', 'str64'), col('rarity', 'str16'),
    col('criteria_type', 'str16', False, "'manual'"), col('criteria_rule_id', 'int'), col('criteria_json', 'text'),
    col('xp_reward', 'int', False, 0), col('max_obtainable', 'int', False, 1),
    col('valid_from', 'datetime'), col('valid_to', 'datetime'), col('is_active', 'smallint', False, 1)] + audit_cols(),
    idx=[('gmf_badges_active', ['tenant_id', 'is_active'], False, None),
         ('gmf_badges_category', ['tenant_id', 'category'], False, None)])

table('achievements', 'Progress-based achievement catalog, owned by the tenant. active_since: when the achievement last became active (UTC); only activity completed on or after it counts. NULL = legacy achievement counting all history.', [
    col('id', 'pk'), T(), col('name', 'str150', False), col('description', 'str255'), col('icon', 'str64'),
    col('category', 'str64'), col('progress_type', 'str32', False), col('target', 'int', False, 1),
    col('scope_type', 'str16'), col('scope_ref', 'str191'), col('config_json', 'text'),
    col('xp_reward', 'int', False, 0), col('badge_id', 'int'), col('is_active', 'smallint', False, 1)] + audit_cols()
    + [col('active_since', 'datetime')],
    idx=[('gmf_achievements_type', ['tenant_id', 'progress_type', 'is_active'], False, None)])

# ---------------------------------------------------------------- learner state + ledger
table('user_state', 'Cached per-learner aggregate. Authoritative source is xp_ledger; xp_total is the effective balance and is never negative. xp_spent_total: points reserved or consumed by reward redemptions (reward_redemptions with refunded_at IS NULL); spendable = xp_total - xp_spent_total; it never changes xp_total, level or rank.', [
    col('id', 'pk'), T(), col('user_id', 'int', False), col('xp_total', 'int', False, 0),
    col('xp_earned_total', 'int', False, 0), col('xp_spent_total', 'int', False, 0), col('level_id', 'int'), col('current_streak', 'int', False, 0),
    col('longest_streak', 'int', False, 0), col('last_activity_date', 'date'),
    col('created_at', 'datetime', False, NOW), col('updated_at', 'datetime')],
    idx=[('gmf_user_state_user', ['user_id'], True, None),
         ('gmf_user_state_rank', ['tenant_id', 'xp_total'], False, None)],
    fks=[('gmf_fk_user_state_level', 'level_id', 'levels')])

table('processed_events', 'Idempotency ledger: one row per (tenant, event, learner, source, rule[, bucket]); unique dedupe_hash.', [
    col('id', 'bigpk'), T(), col('dedupe_hash', 'hash64', False), col('event_name', 'str64', False),
    col('user_id', 'int'), col('source_type', 'str32'), col('source_ref', 'str191'), col('rule_id', 'int'),
    col('processed_at', 'datetime', False, NOW), col('occurred_at', 'datetime')],
    idx=[('gmf_processed_hash', ['dedupe_hash'], True, None),
         ('gmf_processed_user_rule', ['user_id', 'rule_id', 'processed_at'], False, None),
         ('gmf_processed_rule_time', ['rule_id', 'user_id', 'occurred_at'], False, None)])

table('event_log', 'Normalised LMS events observed by the plugin, with outcome (admin Event Log).', [
    col('id', 'bigpk'), T(), col('event_name', 'str64', False), col('raw_event', 'str128'), col('user_id', 'int'),
    col('source_type', 'str32'), col('source_ref', 'str191'), col('course_id', 'int'), col('payload_json', 'text'),
    col('rules_matched', 'int', False, 0), col('result', 'str24', False, "'received'"), col('result_detail', 'str500'),
    col('occurred_at', 'datetime', False, NOW), created()],
    idx=[('gmf_event_log_created', ['tenant_id', 'created_at'], False, None),
         ('gmf_event_log_name', ['tenant_id', 'event_name', 'created_at'], False, None),
         ('gmf_event_log_user', ['user_id', 'created_at'], False, None)])

table('event_outbox', 'Durable delivery queue of normalised LMS events (Phase 4C): written in the LMS transaction that raised the event, processed by RuleEngine inline or by tools/process-events.php. Unique dedupe_hash = sha256(tenant + event identity). Times are UTC. status: pending | processing (leased until available_at) | processed | failed. actor_kind / actor_id: who caused the event (user + id, system, NULL = unknown), captured server-side; not part of the identity (Streak Tracking S2). completed_at: the trusted ORIGINAL time of the reported activity from the persisted LMS record (UTC; NULL = unknown), as opposed to occurred_at, when it was observed.', [
    col('id', 'bigpk'), T(), col('dedupe_hash', 'str64', False), col('event_name', 'str64', False), col('user_id', 'int', False),
    col('source_ref', 'str191', False), col('occurrence', 'str128'), col('raw_event', 'str128'), col('fields_json', 'str2000'),
    col('occurred_at', 'datetime', False), col('status', 'str16', False, "'pending'"), col('attempts', 'int', False, 0),
    col('available_at', 'datetime', False), col('lock_token', 'str32'), col('last_attempt_at', 'datetime'),
    col('processed_at', 'datetime'), col('last_error', 'str500'), col('created_at', 'datetime', False),
    col('actor_kind', 'str16'), col('actor_id', 'int'), col('completed_at', 'datetime')],
    idx=[('gmf_outbox_hash', ['dedupe_hash'], True, None),
         ('gmf_outbox_queue', ['status', 'occurred_at'], False, None),
         ('gmf_outbox_done', ['status', 'processed_at'], False, None)])

table('xp_ledger','Immutable reward transaction ledger. Rows are never updated or deleted; a reversal is a new row pointing at the original (reversal_of_id, unique). amount = requested signed change, applied_amount = change actually applied after the non-negative balance rule, balance_after = effective balance after this row.', [
    col('id', 'bigpk'), T(), col('user_id', 'int', False), col('entry_type', 'str24', False),
    col('reward_type', 'str16', False, "'xp'"), col('reward_ref_id', 'int'), col('status', 'str16', False, "'granted'"),
    col('amount', 'int', False, 0), col('applied_amount', 'int', False, 0), col('balance_after', 'int', False, 0),
    col('source_type', 'str32', False), col('source_ref', 'str191'), col('rule_id', 'int'), col('event_name', 'str64'),
    col('event_log_id', 'bigint'), col('processed_event_id', 'bigint'), col('course_id', 'int'),
    col('description', 'str255'), col('reason', 'str500'), col('context_json', 'text'),
    col('reversal_of_id', 'bigint'), col('created_by', 'int'), created()],
    idx=[('gmf_ledger_user', ['tenant_id', 'user_id', 'created_at'], False, None),
         ('gmf_ledger_created', ['tenant_id', 'created_at'], False, None),
         ('gmf_ledger_course', ['tenant_id', 'course_id', 'created_at'], False, None),
         ('gmf_ledger_rule', ['rule_id', 'user_id'], False, None),
         ('gmf_ledger_source', ['source_type', 'source_ref'], False, None),
         ('gmf_ledger_reversal', ['reversal_of_id'], True, 'reversal_of_id IS NOT NULL')],
    fks=[('gmf_fk_ledger_reversal', 'reversal_of_id', 'xp_ledger')])

table('user_badges', 'Badges awarded to learners. Revocation sets revoked_*; rows are never deleted.', [
    col('id', 'pk'), T(), col('user_id', 'int', False), col('badge_id', 'int', False),
    col('awarded_at', 'datetime', False, NOW), col('awarded_by', 'int'), col('source_type', 'str32'), col('source_ref', 'str191'),
    col('ledger_id', 'bigint'), col('revoked_at', 'datetime'), col('revoked_by', 'int'), col('revoke_reason', 'str500'),
    col('grant_seq', 'int', False, 1), col('grant_key', 'hash64')],
    idx=[('gmf_user_badges_key', ['grant_key'], True, 'grant_key IS NOT NULL'),
         ('gmf_user_badges_user', ['user_id', 'badge_id'], False, None),
         ('gmf_user_badges_badge', ['tenant_id', 'badge_id', 'awarded_at'], False, None)],
    fks=[('gmf_fk_user_badges_badge', 'badge_id', 'badges')])

table('user_achievements', 'Per-learner achievement progress and unlocks (one row per learner and achievement).', [
    col('id', 'pk'), T(), col('user_id', 'int', False), col('achievement_id', 'int', False),
    col('current_progress', 'int', False, 0), col('unlocked_at', 'datetime'), col('unlocked_by', 'int'),
    col('ledger_id', 'bigint'), col('revoked_at', 'datetime'), col('revoked_by', 'int'), col('revoke_reason', 'str500'),
    col('created_at', 'datetime', False, NOW), col('updated_at', 'datetime')],
    idx=[('gmf_user_ach_user', ['user_id', 'unlocked_at'], False, None),
         ('gmf_user_ach_tenant', ['tenant_id', 'unlocked_at'], False, None)],
    fks=[('gmf_fk_user_ach_achievement', 'achievement_id', 'achievements')])

table('notifications', 'Durable celebration queue; shown_at is set once (race-safe) when displayed.', [
    col('id', 'bigpk'), T(), col('user_id', 'int', False), col('kind', 'str24', False), col('payload_json', 'text'),
    col('ledger_id', 'bigint'), created(), col('shown_at', 'datetime'), col('dismissed_at', 'datetime')],
    idx=[('gmf_notifications_pending', ['user_id', 'shown_at'], False, None)])

table('audit_log', 'Manual/admin actions: adjustments, reversals, revokes and configuration changes.', [
    col('id', 'bigpk'), T(), col('actor_user_id', 'int'), col('action', 'str64', False), col('target_type', 'str32', False),
    col('target_id', 'str64'), col('subject_user_id', 'int'), col('reason', 'str500'),
    col('before_json', 'text'), col('after_json', 'text'), col('ip_address', 'str45'), created()],
    idx=[('gmf_audit_created', ['tenant_id', 'created_at'], False, None),
         ('gmf_audit_target', ['target_type', 'target_id'], False, None),
         ('gmf_audit_subject', ['subject_user_id', 'created_at'], False, None)])

# ---------------------------------------------------------------- challenges + streaks + leaderboard
table('challenges', 'Individual challenges (no team challenges).', [
    col('id', 'pk'), T(), col('title', 'str150', False), col('description', 'str500'), col('icon', 'str64'),
    col('challenge_type', 'str32', False), col('trigger_event', 'str64'), col('conditions_json', 'text'),
    col('target', 'int', False, 1), col('participation', 'str16', False, "'open'"), col('max_winners', 'int'),
    col('start_at', 'datetime'), col('end_at', 'datetime'), col('reward_xp', 'int', False, 0), col('reward_badge_id', 'int'),
    col('eligibility_json', 'text'), col('config_json', 'text'), col('status', 'str16', False, "'draft'"),
    col('ended_at', 'datetime'), col('ended_by', 'int'), col('reward_id', 'int')] + audit_cols(),
    idx=[('gmf_challenges_status', ['tenant_id', 'status', 'start_at'], False, None)])

table('challenge_participants', 'Per-learner challenge progress. Winner ranks are unique per challenge (race-safe first-to-complete).', [
    col('id', 'pk'), T(), col('challenge_id', 'int', False), col('user_id', 'int', False), col('progress', 'int', False, 0),
    col('joined_at', 'datetime', False, NOW), col('last_progress_at', 'datetime'), col('completed_at', 'datetime'),
    col('winner_rank', 'int'), col('reward_ledger_id', 'bigint')],
    idx=[('gmf_participants_unique', ['challenge_id', 'user_id'], True, None),
         ('gmf_participants_winner', ['challenge_id', 'winner_rank'], True, 'winner_rank IS NOT NULL'),
         ('gmf_participants_user', ['user_id', 'completed_at'], False, None)],
    fks=[('gmf_fk_participants_challenge', 'challenge_id', 'challenges')])

table('challenge_progress', 'Qualifying events counted towards a learner\'s challenge (Phase 5A): one row per (challenge, learner, normalized event occurrence) - unique progress_key, so a redelivered or retried event never counts twice. Progress is derived from these rows: distinct unit_key (Milestone / First to complete / Score) or consecutive activity_date (Streak).', [
    col('id', 'bigpk'), T(), col('challenge_id', 'int', False), col('user_id', 'int', False), col('progress_key', 'hash64', False),
    col('event_name', 'str64', False), col('unit_key', 'str191', False), col('activity_date', 'date', False),
    col('occurred_at', 'datetime', False), created()],
    idx=[('gmf_challenge_progress_key', ['progress_key'], True, None),
         ('gmf_challenge_progress_learner', ['challenge_id', 'user_id', 'activity_date'], False, None)],
    fks=[('gmf_fk_challenge_progress_challenge', 'challenge_id', 'challenges')])

# ---------------------------------------------------------------- rewards catalogue, redemptions, challenge gifts
table('rewards', 'Shared reward catalogue (points redemption and challenge gifts). reward_type: physical | course | custom. points_cost NULL = not purchasable with points (challenge-only). stock_remaining NULL = unlimited. image_path is relative to the private reward image root and is never sent to a browser. Archived, never deleted.', [
    col('id', 'pk'), T(), col('name', 'str150', False), col('description', 'str1000'), col('reward_type', 'str16', False, "'physical'"),
    col('points_cost', 'int'), col('image_path', 'str255'), col('image_hash', 'char16'), col('instructions', 'str1000'),
    col('course_id', 'int'), col('stock_remaining', 'int'), col('max_per_learner', 'int'),
    col('available_from', 'datetime'), col('available_until', 'datetime'), col('eligibility_json', 'text'),
    col('is_active', 'smallint', False, 1), col('auto_approve', 'smallint', False, 0)] + audit_cols(),
    idx=[('gmf_rewards_active', ['tenant_id', 'is_active', 'archived_at'], False, None)])

table('reward_redemptions', 'Points redemption requests. request_uuid is globally unique (idempotency). points_cost and snap_* are copied at creation so history survives catalogue edits. refunded_at NULL = the points are still reserved or consumed (counts in user_state.xp_spent_total, fulfilled included).', [
    col('id', 'pk'), T(), col('request_uuid', 'char36', False), col('reward_id', 'int', False), col('user_id', 'int', False),
    col('status', 'str24', False, "'pending'"), col('points_cost', 'int', False, 0), col('refunded_at', 'datetime'),
    col('enrolled_at', 'datetime'), col('requested_at', 'datetime', False, NOW), col('decided_at', 'datetime'), col('decided_by', 'int'),
    col('fulfilled_at', 'datetime'), col('fulfilled_by', 'int'), col('learner_note', 'str255'), col('admin_note', 'str500'),
    col('snap_type', 'str16', False, "'physical'"), col('snap_name', 'str150', False), col('snap_description', 'str1000'),
    col('snap_image_path', 'str255'), col('snap_image_hash', 'char16'), col('snap_instructions', 'str1000'), col('snap_course_id', 'int')],
    idx=[('gmf_redemptions_uuid', ['request_uuid'], True, None),
         ('gmf_redemptions_user', ['tenant_id', 'user_id', 'reward_id'], False, None),
         ('gmf_redemptions_status', ['tenant_id', 'status'], False, None)],
    fks=[('gmf_fk_redemptions_reward', 'reward_id', 'rewards')])

table('challenge_gift_awards', 'Challenge-earned gifts (no points involved). One per learner and challenge. status: awaiting_stock | qualified | ready_for_collection | fulfilled | cancelled. winner_rank is copied from challenge_participants and fixes the allocation order. stock_held: 1 once a unit of stock is allocated to this award.', [
    col('id', 'pk'), T(), col('challenge_id', 'int', False), col('user_id', 'int', False), col('reward_id', 'int', False),
    col('status', 'str24', False, "'awaiting_stock'"), col('winner_rank', 'int'), col('stock_held', 'smallint', False, 0),
    col('qualified_at', 'datetime', False, NOW), col('allocated_at', 'datetime'), col('fulfilled_at', 'datetime'), col('fulfilled_by', 'int'),
    col('admin_note', 'str500'), col('snap_challenge_title', 'str150'), col('snap_type', 'str16', False, "'physical'"),
    col('snap_name', 'str150', False), col('snap_description', 'str1000'), col('snap_image_path', 'str255'),
    col('snap_image_hash', 'char16'), col('snap_instructions', 'str1000'), col('snap_course_id', 'int')],
    idx=[('gmf_gift_awards_unique', ['challenge_id', 'user_id'], True, None),
         ('gmf_gift_awards_alloc', ['reward_id', 'status', 'qualified_at'], False, None),
         ('gmf_gift_awards_user', ['tenant_id', 'user_id'], False, None)],
    fks=[('gmf_fk_gift_awards_challenge', 'challenge_id', 'challenges'), ('gmf_fk_gift_awards_reward', 'reward_id', 'rewards')])

table('reward_events', 'Immutable audit of reward status changes, stock changes, refunds, allocations and enrolment attempts. Rows are never updated or deleted. subject_type: redemption | gift_award | reward | operation.', [
    col('id', 'bigpk'), T(), col('subject_type', 'str16', False), col('subject_id', 'int', False), col('from_status', 'str24'),
    col('to_status', 'str24'), col('actor_kind', 'str16'), col('actor_id', 'int'), col('note', 'str500'), created()],
    idx=[('gmf_reward_events_subject', ['subject_type', 'subject_id'], False, None),
         ('gmf_reward_events_created', ['tenant_id', 'created_at'], False, None)])

table('reward_operations', 'Durable outbox for after-commit work on a redemption (course enrolment). op_key is globally unique. status: pending | processing (leased until available_at) | done | failed. attempts counts automatic attempts since the start or the last manual retry.', [
    col('id', 'pk'), T(), col('op_key', 'str80', False), col('kind', 'str16', False, "'course_enroll'"), col('redemption_id', 'int', False),
    col('status', 'str16', False, "'pending'"), col('attempts', 'int', False, 0), col('manual_retries', 'int', False, 0),
    col('available_at', 'datetime', False), col('lock_token', 'str32'), col('last_attempt_at', 'datetime'), col('done_at', 'datetime'),
    col('failed_at', 'datetime'), col('last_error', 'str500'), created()],
    idx=[('gmf_reward_ops_key', ['op_key'], True, None),
         ('gmf_reward_ops_queue', ['status', 'available_at'], False, None)],
    fks=[('gmf_fk_reward_ops_redemption', 'redemption_id', 'reward_redemptions')])

table('streak_log', 'Authoritative qualifying learning days (Streak Tracking): one row per tenant, learner and LMS-timezone calendar day. categories is a bit set of the qualifying activity kinds seen that day (Streaks\\StreakCategory); streak summaries on user_state are rebuilt from these rows. Rows are kept (never purged).', [
    col('id', 'bigpk'), T(), col('user_id', 'int', False), col('activity_date', 'date', False),
    col('qualifying_event', 'str64'), col('categories', 'int', False, 0), created()],
    idx=[('gmf_streak_tenant', ['tenant_id', 'activity_date'], False, None)])

table('badge_shares', 'Public share links of earned badges (Badge sharing). token is the unguessable id of the public page (share-badge.php); user_badge_id is the grant shown, and a revoked grant shows as revoked. stopped_at is set when the learner stops sharing: the link stops working, and sharing again makes a new token. Rows are kept.', [
    col('id', 'pk'), T(), col('user_id', 'int', False), col('badge_id', 'int', False), col('user_badge_id', 'int', False),
    col('token', 'hash64', False), created(), col('stopped_at', 'datetime')],
    idx=[('gmf_badge_shares_token', ['token'], True, None),
         ('gmf_badge_shares_user', ['tenant_id', 'user_id', 'badge_id'], False, None)],
    fks=[('gmf_fk_badge_shares_grant', 'user_badge_id', 'user_badges')])

table('ob_keys', 'Open Badges 3.0 signing keys of a tenant (OpenBadges\\KeyStore). One active key (retired_at IS NULL) signs new credentials; retired keys stay published so older credentials keep verifying. private_key is encrypted (sodium secretbox), never stored in clear.', [
    col('id', 'pk'), T(), col('kid', 'str64', False), col('algorithm', 'str16', False, "'RS256'"),
    col('public_jwk', 'text', False), col('private_key', 'text', False), created(), col('retired_at', 'datetime')],
    idx=[('gmf_ob_keys_kid', ['kid'], True, None)])

table('ob_credentials', 'Open Badges 3.0 credentials (OpenBadgeCredential, signed as a VC-JWT) issued for a learner\'s badge grant. credential_uuid is the public id of the credential; a revoked grant puts the credential on the tenant\'s revocation list. Rows are kept.', [
    col('id', 'pk'), T(), col('credential_uuid', 'str64', False), col('user_id', 'int', False), col('badge_id', 'int', False),
    col('user_badge_id', 'int', False), col('key_id', 'int', False), col('issued_at', 'datetime', False, NOW), col('jwt', 'text', False)],
    idx=[('gmf_ob_cred_uuid', ['credential_uuid'], True, None),
         ('gmf_ob_cred_user', ['tenant_id', 'user_id', 'badge_id'], False, None)],
    fks=[('gmf_fk_ob_cred_grant', 'user_badge_id', 'user_badges'), ('gmf_fk_ob_cred_key', 'key_id', 'ob_keys')])

table('leaderboard_cache', 'Optional materialised standings. scope_id = 0 for the global scope.', [
    col('id', 'bigpk'), T(), col('period_type', 'str16', False), col('period_key', 'str16', False),
    col('scope_type', 'str16', False, "'global'"), col('scope_id', 'int', False, 0), col('user_id', 'int', False),
    col('xp', 'int', False, 0), col('rank_position', 'int', False, 0), col('computed_at', 'datetime', False, NOW)],
    idx=[('gmf_lb_cache_unique', ['period_type', 'period_key', 'scope_type', 'scope_id', 'user_id'], True, None),
         ('gmf_lb_cache_rank', ['tenant_id', 'period_type', 'period_key', 'scope_type', 'scope_id', 'rank_position'], False, None)])

# ---------------------------------------------------------------- polls
table('polls', 'Polls: single_choice, multiple_choice (max_selections) or rating_scale (scale_min..scale_max, optional end labels).', [
    col('id', 'pk'), T(), col('question', 'str255', False), col('description', 'str500'),
    col('poll_type', 'str24', False, "'single_choice'"), col('max_selections', 'int'), col('scale_min', 'int'), col('scale_max', 'int'),
    col('rating_low_label', 'str64'), col('rating_high_label', 'str64'),
    col('start_at', 'datetime'), col('end_at', 'datetime'), col('xp_reward', 'int', False, 0),
    col('is_anonymous', 'smallint', False, 0), col('show_results', 'smallint', False, 1), col('status', 'str16', False, "'draft'"),
    col('closed_at', 'datetime'), col('closed_by', 'int')] + audit_cols(),
    idx=[('gmf_polls_status', ['tenant_id', 'status', 'start_at'], False, None)])

table('poll_options', 'Answer options of a poll, in display order.', [
    col('id', 'pk'), T(), col('poll_id', 'int', False), col('label', 'str255', False), col('sort_order', 'int', False, 0)],
    idx=[('gmf_poll_options_poll', ['poll_id', 'sort_order'], False, None)],
    fks=[('gmf_fk_poll_options_poll', 'poll_id', 'polls')])

table('poll_responses', 'One submission per learner per poll (unique), for every poll type.', [
    col('id', 'pk'), T(), col('poll_id', 'int', False), col('user_id', 'int', False), col('rating', 'int'),
    col('submitted_at', 'datetime', False, NOW), col('ledger_id', 'bigint')],
    idx=[('gmf_poll_responses_once', ['poll_id', 'user_id'], True, None),
         ('gmf_poll_responses_user', ['user_id', 'submitted_at'], False, None),
         ('gmf_poll_responses_rating', ['poll_id', 'rating'], False, None)],
    fks=[('gmf_fk_poll_responses_poll', 'poll_id', 'polls')])

table('poll_response_options', 'Options chosen in a response (several for multiple_choice).', [
    col('id', 'pk'), T(), col('response_id', 'int', False), col('poll_id', 'int', False), col('option_id', 'int', False)],
    idx=[('gmf_poll_choice_unique', ['response_id', 'option_id'], True, None),
         ('gmf_poll_choice_option', ['poll_id', 'option_id'], False, None)],
    fks=[('gmf_fk_poll_choice_response', 'response_id', 'poll_responses'),
         ('gmf_fk_poll_choice_option', 'option_id', 'poll_options')])

# ---------------------------------------------------------------- quizzes
table('quizzes', 'Lightweight gamification quizzes (not the LMS Test module).', [
    col('id', 'pk'), T(), col('title', 'str255', False), col('description', 'str500'), col('icon', 'str64'),
    col('pass_score', 'int', False, 70), col('attempts_allowed', 'int'), col('time_limit_seconds', 'int'),
    col('xp_reward', 'int', False, 0), col('perfect_bonus', 'int', False, 0), col('reward_badge_id', 'int'),
    col('show_feedback', 'smallint', False, 1), col('include_in_leaderboard', 'smallint', False, 1),
    col('start_at', 'datetime'), col('end_at', 'datetime'), col('status', 'str16', False, "'draft'")] + audit_cols(),
    idx=[('gmf_quizzes_status', ['tenant_id', 'status', 'start_at'], False, None)])

table('quiz_questions', 'Quiz questions, in display order.', [
    col('id', 'pk'), T(), col('quiz_id', 'int', False), col('prompt', 'str1000', False),
    col('question_type', 'str16', False, "'single'"), col('explanation', 'str1000'), col('points', 'int', False, 1),
    col('sort_order', 'int', False, 0)],
    idx=[('gmf_quiz_questions_quiz', ['quiz_id', 'sort_order'], False, None)],
    fks=[('gmf_fk_quiz_questions_quiz', 'quiz_id', 'quizzes')])

table('quiz_options', 'Options of a quiz question. is_correct is server-side only and must never be sent to learners.', [
    col('id', 'pk'), T(), col('question_id', 'int', False), col('label', 'str500', False),
    col('is_correct', 'smallint', False, 0), col('sort_order', 'int', False, 0)],
    idx=[('gmf_quiz_options_question', ['question_id', 'sort_order'], False, None)],
    fks=[('gmf_fk_quiz_options_question', 'question_id', 'quiz_questions')])

table('quiz_attempts', 'Server-side quiz attempts; (quiz, learner, attempt_number) unique so the attempt limit is race-safe.', [
    col('id', 'pk'), T(), col('quiz_id', 'int', False), col('user_id', 'int', False), col('attempt_number', 'int', False),
    col('status', 'str16', False, "'in_progress'"), col('started_at', 'datetime', False, NOW), col('submitted_at', 'datetime'),
    col('question_count', 'int', False, 0), col('correct_count', 'int', False, 0), col('score_pct', 'int'),
    col('passed', 'smallint'), col('is_perfect', 'smallint'), col('xp_awarded', 'int', False, 0), col('ledger_id', 'bigint'),
    col('score', 'int'), col('max_score', 'int')],
    idx=[('gmf_quiz_attempts_unique', ['quiz_id', 'user_id', 'attempt_number'], True, None),
         ('gmf_quiz_attempts_user', ['user_id', 'submitted_at'], False, None),
         ('gmf_quiz_attempts_score', ['quiz_id', 'status', 'score_pct'], False, None)],
    fks=[('gmf_fk_quiz_attempts_quiz', 'quiz_id', 'quizzes')])

table('quiz_answers', 'Options selected in a quiz attempt (scored server-side).', [
    col('id', 'bigpk'), T(), col('attempt_id', 'int', False), col('question_id', 'int', False), col('option_id', 'int', False),
    col('is_correct', 'smallint', False, 0)],
    idx=[('gmf_quiz_answers_unique', ['attempt_id', 'question_id', 'option_id'], True, None)],
    fks=[('gmf_fk_quiz_answers_attempt', 'attempt_id', 'quiz_attempts'),
         ('gmf_fk_quiz_answers_question', 'question_id', 'quiz_questions'),
         ('gmf_fk_quiz_answers_option', 'option_id', 'quiz_options')])

# ---------------------------------------------------------------- seeds (Enterprise: tenant_id IS NULL)
SETTINGS = [('enabled', 'on'), ('xp_singular', 'XP'), ('xp_plural', 'XP'), ('xp_symbol', ''),
            ('notification_position', 'top-right'), ('celebration_level', 'standard')]
LEVELS = [(1, 'Beginner', 'Just getting started.', 0, 'sprout', 'slate'),
          (2, 'Explorer', 'Building momentum across courses.', 500, 'compass', 'blue'),
          (3, 'Achiever', 'Consistently finishing what you start.', 1500, 'target', 'purple'),
          (4, 'Expert', 'Deep, demonstrated mastery.', 3500, 'award', 'orange'),
          (5, 'Master', 'The top of the learning curve.', 7500, 'crown', 'yellow')]

def typ(t, drv):
    my = drv == 'mysqli'
    if t == 'pk': return 'INT AUTO_INCREMENT PRIMARY KEY' if my else 'INT IDENTITY(1,1) PRIMARY KEY'
    if t == 'bigpk': return 'BIGINT AUTO_INCREMENT PRIMARY KEY' if my else 'BIGINT IDENTITY(1,1) PRIMARY KEY'
    if t in ('int', 'bigint', 'smallint', 'date'): return t.upper()
    if t == 'datetime': return 'DATETIME'
    if t == 'text': return 'TEXT' if my else 'NVARCHAR(MAX)'
    if t == 'hash64': return 'CHAR(64)' if my else 'NVARCHAR(64)'
    if t.startswith('char'): return 'CHAR(%s)' % t[4:]
    if t.startswith('str'): return ('VARCHAR(%s)' if my else 'NVARCHAR(%s)') % t[3:]
    raise ValueError(t)

def coldef(c, drv):
    name, t, null, default = c
    s = '%s %s' % (name, typ(t, drv))
    if t in ('pk', 'bigpk'): return s
    s += ' NULL' if null else ' NOT NULL'
    if default is NOW:
        s += ' DEFAULT CURRENT_TIMESTAMP' if drv == 'mysqli' else ' DEFAULT GETDATE()'
    elif default is not None:
        s += ' DEFAULT %s' % default
    return s

HEADER = """-- LMS Gamification schema (%s). GENERATED by tools/gen-schema.py - do not
-- edit by hand; db/mysqli, db/mssql and src/Install/CanonicalSchema.php come
-- from one spec (tests/Schema checks they agree).
--
-- Applied by the plugin's SchemaInstaller (Plugin::install / Plugin::update),
-- not by the Plugin Manager's SQL importer: the installer first checks that
-- any learning_gamification_* table already present is a version of THIS
-- schema, stops at the first failing statement and verifies the result.
--
-- Idempotent: runs on every install AND every update. Existing tables and
-- data are never dropped or rewritten; seeds only insert missing rows.
--
-- Tenancy: every table has a nullable tenant_id. Cloud tenant rows carry the
-- tenant id; Enterprise rows are tenant_id IS NULL (never 0).
%s
-- Statement rules (SchemaInstaller splits exactly like PluginmanagerAdm::
-- importSqlFile): statements are split on a semicolon at end of line and
-- comment lines are stripped, so no statement
-- may contain an end-of-line semicolon. Avoid ISNULL( and WHERE 1 (rewritten
-- by the MSSQL driver) and question marks or colon-names (PDO placeholders).
"""

MYSQL_NOTE = """--
-- Uniqueness per tenant: MySQL treats NULLs as distinct in a UNIQUE index, so
-- (tenant_id, key) alone would allow duplicate Enterprise rows. Tables that
-- need per-tenant uniqueness add tenant_uq, a STORED generated column
-- COALESCE(tenant_id, -1) used ONLY by those unique indexes (tenant_id itself
-- stays NULL for Enterprise). Nullable single-column UNIQUE indexes
-- (reversal_of_id, winner_rank) rely on NULLs being distinct.
-- Grant history (user_badges, user_achievements): the unique key starts with
-- the foreign-key column (it also backs the FK) and ends with tenant_uq, a
-- VIRTUAL generated COALESCE(tenant_id, -1) (added instantly on upgrade).
-- The streak day log (streak_log) uses the same VIRTUAL tenant_uq: one row
-- per (learner, day, tenant)."""
MSSQL_NOTE = """--
-- Uniqueness per tenant: SQL Server treats NULLs as equal in a UNIQUE index,
-- so UNIQUE (tenant_id, key) already allows one Enterprise (NULL) row per key.
-- The flip side: a UNIQUE index on a nullable column allows only one NULL, so
-- reversal_of_id and winner_rank use filtered unique indexes (WHERE ... IS NOT
-- NULL). Filtered indexes need QUOTED_IDENTIFIER/ANSI_NULLS ON (the PDO
-- sqlsrv / ODBC default).
-- Grant history (user_badges, user_achievements): the unique key starts with
-- the foreign-key column and ends with tenant_id (one Enterprise row per key).
-- The streak day log (streak_log): UNIQUE (user_id, activity_date, tenant_id)."""

# Columns / indexes added after a table's first release (M5). CREATE TABLE
# above already has them on a fresh install; these guarded statements add them
# to tables created by an earlier version and do nothing otherwise.
ADDED_COLUMNS = [('user_badges', [('grant_seq', 'int', False, 1), ('grant_key', 'hash64', True, None)]),
                 ('processed_events', [('occurred_at', 'datetime', True, None)]),
                 ('polls', [('rating_low_label', 'str64', True, None), ('rating_high_label', 'str64', True, None)]),
                 ('quiz_attempts', [('score', 'int', True, None), ('max_score', 'int', True, None)]),
                 ('streak_log', [('categories', 'int', False, 0)]),
                 ('event_outbox', [('actor_kind', 'str16', True, None), ('actor_id', 'int', True, None), ('completed_at', 'datetime', True, None)]),
                 ('rules', [('active_since', 'datetime', True, None)]),
                 ('achievements', [('active_since', 'datetime', True, None)]),
                 ('user_state', [('xp_spent_total', 'int', False, 0)]),
                 ('challenges', [('reward_id', 'int', True, None)])]
ADDED_INDEXES = [('levels', 'gmf_levels_threshold'), ('user_badges', 'gmf_user_badges_key'),
                 ('processed_events', 'gmf_processed_rule_time'), ('poll_responses', 'gmf_poll_responses_rating'),
                 ('quiz_attempts', 'gmf_quiz_attempts_score')]

# Tenant-aware uniqueness (approved design C): unique keys of grant history
# tables (and of the streak day log, Streak Tracking S1) that were released
# WITHOUT the tenant, replaced in place:
# (table, new unique index, key columns before the tenant, released index).
# The grant keys start with the foreign-key column, so on MySQL / MariaDB they
# also back the foreign key (InnoDB needs an index leading with badge_id /
# achievement_id - the released key was that index); streak_log has no
# foreign key and keeps its released column order. The tenant comes last:
#   MySQL / MariaDB  tenant_uq, a VIRTUAL generated COALESCE(tenant_id, -1)
#                    (NULLs are distinct in a MySQL unique index; VIRTUAL so
#                    an existing table gets it instantly, without a rebuild)
#   SQL Server       tenant_id itself (NULLs compare equal in a unique index)
# Upgrade order, each step guarded and idempotent: add tenant_uq; create the
# new key; drop the released key ONLY when the new key exists with exactly
# this definition (unique, these columns in this order, not filtered).
TENANT_KEYS = [('user_badges', 'gmf_user_badges_tenant_seq', ['badge_id', 'user_id', 'grant_seq'], 'gmf_user_badges_seq'),
               ('user_achievements', 'gmf_user_ach_tenant_unique', ['achievement_id', 'user_id'], 'gmf_user_ach_unique'),
               ('streak_log', 'gmf_streak_tenant_day', ['user_id', 'activity_date'], 'gmf_streak_day')]
TENANT_KEY_TABLES = {t for t, _n, _c, _o in TENANT_KEYS}
TENANT_UQ_VIRTUAL = 'tenant_uq INT AS (COALESCE(tenant_id, -1)) VIRTUAL'

def tenant_key_columns(cols, drv):
    return cols + ['tenant_uq' if drv == 'mysqli' else 'tenant_id']

# Text columns widened after their first release (Phase 5C): (table, column
# spec). A guarded statement widens a narrower column in place; the data is
# kept and nothing happens once the column is wide enough.
WIDENED = [('quizzes', ('title', 'str255', False, None))]

# SHA-256 keys looked up by equality (hash64): CHAR(64) on MySQL, NVARCHAR(64)
# on SQL Server. The plugin sends strings to SQL Server as NVARCHAR literals;
# against a CHAR column that conversion is non-sargable under SQL collations
# (index scan instead of seek). Columns released as CHAR(64) are converted on
# SQL Server by a guarded upgrade statement: (table, column, unique index,
# NOT NULL, filter). Until then the installer's pre-check accepts the old type.
RETYPED = [('processed_events', 'dedupe_hash', 'gmf_processed_hash', True, None),
           ('user_badges', 'grant_key', 'gmf_user_badges_key', False, 'grant_key IS NOT NULL')]

def index_sql(t, iname, drv):
    my = drv == 'mysqli'
    name = P + t['short']
    for n, icols in t['tu']:
        if n == iname:
            return ('ALTER TABLE %s ADD UNIQUE KEY %s (tenant_uq, %s)' % (name, n, ', '.join(icols))) if my else \
                   ('CREATE UNIQUE INDEX %s ON %s (tenant_id, %s)' % (n, name, ', '.join(icols)))
    for n, icols, uniq, filt in t['idx']:
        if n == iname:
            return ('ALTER TABLE %s ADD %sKEY %s (%s)' % (name, 'UNIQUE ' if uniq else '', n, ', '.join(icols))) if my else \
                   ('CREATE %sINDEX %s ON %s (%s)%s' % ('UNIQUE ' if uniq else '', n, name, ', '.join(icols), (' WHERE ' + filt) if filt else ''))
    raise ValueError(iname)

def migrations(drv):
    my = drv == 'mysqli'
    byname = {t['short']: t for t in TABLES}
    out = ['\n-- Columns and indexes added after a table was first released (M5, M6). Guarded, so each' ,
           '-- runs once: they upgrade tables made by an earlier version (on SQL Server they' ,
           '-- also create those indexes on a fresh install - see the CREATE TABLE blocks).']
    for short, cols in ADDED_COLUMNS:
        name = P + short
        for c in cols:
            if my:
                stmt = 'ALTER TABLE %s ADD COLUMN %s' % (name, coldef(c, drv))
                out.append("SET @gmf_sql = (SELECT IF(COUNT(*) = 0, '%s', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '%s' AND column_name = '%s');" % (stmt, name, c[0]))
                out.append('PREPARE gmf_stmt FROM @gmf_sql;')
                out.append('EXECUTE gmf_stmt;')
                out.append('DEALLOCATE PREPARE gmf_stmt;')
            else:
                out.append("IF COL_LENGTH('%s', '%s') IS NULL ALTER TABLE %s ADD %s;" % (name, c[0], name, coldef(c, drv)))
    for short, iname in ADDED_INDEXES:
        name = P + short
        stmt = index_sql(byname[short], iname, drv)
        if my:
            out.append("SET @gmf_sql = (SELECT IF(COUNT(*) = 0, '%s', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '%s' AND index_name = '%s');" % (stmt, name, iname))
            out.append('PREPARE gmf_stmt FROM @gmf_sql;')
            out.append('EXECUTE gmf_stmt;')
            out.append('DEALLOCATE PREPARE gmf_stmt;')
        else:
            out.append("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = '%s' AND object_id = OBJECT_ID('%s')) %s;" % (iname, name, stmt))
    out.append('-- Tenant-aware uniqueness (TENANT_KEYS in tools/gen-schema.py): add the tenant key,')
    out.append('-- create the new unique index, and only then drop the released tenant-blind one.')
    for short, new, cols, old in TENANT_KEYS:
        name = P + short
        keycols = tenant_key_columns(cols, drv)
        if my:
            steps = [("IF(COUNT(*) = 0, 'ALTER TABLE %s ADD COLUMN %s', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '%s' AND column_name = 'tenant_uq'" % (name, TENANT_UQ_VIRTUAL, name)),
                     ("IF(COUNT(*) = 0, 'ALTER TABLE %s ADD UNIQUE KEY %s (%s)', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '%s' AND index_name = '%s'" % (name, new, ', '.join(keycols), name, new))]
            match = ' OR '.join("(seq_in_index = %d AND column_name = '%s')" % (i + 1, c) for i, c in enumerate(keycols))
            steps.append("IF(COUNT(*) = %d AND MAX(non_unique) = 0"
                         " AND (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '%s' AND index_name = '%s') = %d"
                         " AND (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '%s' AND index_name = '%s') > 0,"
                         " 'ALTER TABLE %s DROP INDEX %s', 'DO 0') FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '%s' AND index_name = '%s' AND (%s)"
                         % (len(keycols), name, new, len(keycols), name, old, name, old, name, new, match))
            for step in steps:
                out.append('SET @gmf_sql = (SELECT %s);' % step)
                out.append('PREPARE gmf_stmt FROM @gmf_sql;')
                out.append('EXECUTE gmf_stmt;')
                out.append('DEALLOCATE PREPARE gmf_stmt;')
        else:
            out.append("IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = '%s' AND object_id = OBJECT_ID('%s')) CREATE UNIQUE INDEX %s ON %s (%s);" % (new, name, new, name, ', '.join(keycols)))
            match = ' OR '.join("(ic.key_ordinal = %d AND c.name = '%s')" % (i + 1, c) for i, c in enumerate(keycols))
            join = ('sys.indexes i JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id'
                    ' JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id')
            out.append("IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = '%s' AND object_id = OBJECT_ID('%s'))"
                       " AND (SELECT COUNT(*) FROM %s WHERE i.object_id = OBJECT_ID('%s') AND i.name = '%s' AND i.is_unique = 1 AND i.has_filter = 0 AND (%s)) = %d"
                       " AND (SELECT COUNT(*) FROM %s WHERE i.object_id = OBJECT_ID('%s') AND i.name = '%s' AND ic.key_ordinal > 0) = %d"
                       " DROP INDEX %s ON %s;"
                       % (old, name, join, name, new, match, len(keycols), join, name, new, len(keycols), old, name))
    for short, c in WIDENED:
        name = P + short
        length = int(c[1][3:])
        if my:
            stmt = 'ALTER TABLE %s MODIFY COLUMN %s' % (name, coldef(c, drv))
            out.append("SET @gmf_sql = (SELECT IF(COUNT(*) = 1, '%s', 'DO 0') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '%s' AND column_name = '%s' AND character_maximum_length < %d);" % (stmt, name, c[0], length))
            out.append('PREPARE gmf_stmt FROM @gmf_sql;')
            out.append('EXECUTE gmf_stmt;')
            out.append('DEALLOCATE PREPARE gmf_stmt;')
        else:
            out.append("IF COL_LENGTH('%s', '%s') < %d ALTER TABLE %s ALTER COLUMN %s;" % (name, c[0], 2 * length, name, coldef(c, drv)))
    if not my:
        out.append('-- Hash keys released as CHAR(64): NVARCHAR(64) on SQL Server (see RETYPED in tools/gen-schema.py).')
        out.append('-- The unique index is rebuilt around the type change; the data is kept.')
        for short, column, iname, notnull, filt in RETYPED:
            name = P + short
            out.append("IF EXISTS (SELECT 1 FROM sys.columns WHERE object_id = OBJECT_ID('%s') AND name = '%s' AND system_type_id = TYPE_ID('char'))\nBEGIN\n"
                       "    IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = '%s' AND object_id = OBJECT_ID('%s')) DROP INDEX %s ON %s\n"
                       "    ALTER TABLE %s ALTER COLUMN %s NVARCHAR(64) %s\n"
                       "    CREATE UNIQUE INDEX %s ON %s (%s)%s\nEND;"
                       % (name, column, iname, name, iname, name, name, column, 'NOT NULL' if notnull else 'NULL', iname, name, column, (' WHERE ' + filt) if filt else ''))
    return out

def gen(drv):
    my = drv == 'mysqli'
    out = [HEADER % ('MySQL' if my else 'SQL Server', MYSQL_NOTE if my else MSSQL_NOTE)]
    for t in TABLES:
        name = P + t['short']
        out.append('\n-- %s: %s' % (name, t['comment']))
        cols = [coldef(c, drv) for c in t['cols']]
        if my:
            if t['tu']:
                cols.append('tenant_uq INT AS (COALESCE(tenant_id, -1)) STORED')
            for iname, icols in t['tu']:
                cols.append('UNIQUE KEY %s (tenant_uq, %s)' % (iname, ', '.join(icols)))
            for short, new, kcols, _old in TENANT_KEYS:
                if short == t['short']:
                    cols.append(TENANT_UQ_VIRTUAL)
                    cols.append('UNIQUE KEY %s (%s)' % (new, ', '.join(tenant_key_columns(kcols, drv))))
            for iname, icols, uniq, _f in t['idx']:
                cols.append('%sKEY %s (%s)' % ('UNIQUE ' if uniq else '', iname, ', '.join(icols)))
            cols.append('KEY %s_tenant (tenant_id)' % ('gmf_' + t['short']))
            for fname, fcol, ref in t['fks']:
                cols.append('CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (id)' % (fname, fcol, P + ref))
            out.append('CREATE TABLE IF NOT EXISTS %s (\n    %s\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;' % (name, ',\n    '.join(cols)))
        else:
            for fname, fcol, ref in t['fks']:
                cols.append('CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (id)' % (fname, fcol, P + ref))
            body = ['    CREATE TABLE %s (\n        %s\n    )' % (name, ',\n        '.join(cols))]
            # SQL Server compiles this whole batch even when the table exists,
            # so indexes on columns added later (ADDED_INDEXES) are created
            # only by the guarded upgrade statements, never inside this block.
            late = {i for s_, i in ADDED_INDEXES if s_ == t['short']}
            for iname, icols in t['tu']:
                if iname in late: continue
                body.append('    CREATE UNIQUE INDEX %s ON %s (tenant_id, %s)' % (iname, name, ', '.join(icols)))
            for iname, icols, uniq, filt in t['idx']:
                if iname in late: continue
                body.append('    CREATE %sINDEX %s ON %s (%s)%s' % ('UNIQUE ' if uniq else '', iname, name, ', '.join(icols), (' WHERE ' + filt) if filt else ''))
            body.append('    CREATE INDEX %s_tenant ON %s (tenant_id)' % ('gmf_' + t['short'], name))
            out.append("IF OBJECT_ID('%s', 'U') IS NULL\nBEGIN\n%s\nEND;" % (name, '\n'.join(body)))

    out.extend(migrations(drv))
    out.append('\n-- Seeds for the Enterprise tenant (tenant_id IS NULL). Cloud tenants are seeded')
    out.append('-- by the plugin on first use. Only missing rows are inserted, so admin changes')
    out.append('-- and deletions are never overwritten by a later update.')
    s = P + 'settings'
    for k, v in SETTINGS:
        out.append("INSERT INTO %s (tenant_id, setting_key, setting_value) SELECT NULL, '%s', '%s'%s WHERE NOT EXISTS (SELECT 1 FROM %s WHERE tenant_id IS NULL AND setting_key = '%s');"
                   % (s, k, v, ' FROM DUAL' if my else '', s, k))
    lv = P + 'levels'
    rows = '\n    UNION ALL '.join("SELECT %d AS level_number, '%s' AS name, '%s' AS description, %d AS min_xp, '%s' AS icon, '%s' AS tone, %d AS sort_order" % (n, nm, d, x, i, tn, n) for n, nm, d, x, i, tn in LEVELS)
    out.append("INSERT INTO %s (tenant_id, level_number, name, description, min_xp, icon, tone, is_active, sort_order)\nSELECT NULL, seed.level_number, seed.name, seed.description, seed.min_xp, seed.icon, seed.tone, 1, seed.sort_order\nFROM (%s) seed\nWHERE NOT EXISTS (SELECT 1 FROM %s WHERE tenant_id IS NULL);" % (lv, rows, lv))
    return '\n'.join(out) + '\n'

STUB = """-- LMS Gamification: this file intentionally executes NOTHING.
--
-- The Plugin Manager imports install.sql / update.sql with
-- PluginmanagerAdm::importSqlFile(), which runs every statement even after one
-- fails and keeps a table that already exists (CREATE TABLE IF NOT EXISTS)
-- whatever its structure. A database holding learning_gamification_* tables
-- from another schema then produced a flood of cascading errors and a
-- half-installed plugin.
--
-- The schema lives in schema.sql and is applied by Plugin::install() /
-- Plugin::update() through src/Install/SchemaInstaller, which:
--   1. refuses (before running anything) when an existing table is not a
--      version of this schema, naming the table and the difference;
--   2. runs the statements in order and stops at the first failure;
--   3. verifies tables, columns, id types, foreign keys and seeds, and
--      reports failure to the Plugin Manager otherwise.
"""

def php_model():
    fam = {'pk': 'int', 'bigpk': 'bigint', 'int': 'int', 'bigint': 'bigint', 'smallint': 'smallint', 'date': 'date', 'datetime': 'datetime'}
    def family(t, drv):
        if t in fam: return fam[t]
        if t == 'text': return 'text' if drv == 'mysqli' else 'nvarchar'
        if t == 'hash64': return 'char' if drv == 'mysqli' else 'nvarchar'
        if t.startswith('char'): return 'char'
        if t.startswith('str'): return 'varchar' if drv == 'mysqli' else 'nvarchar'
        raise ValueError(t)
    retyped = {}
    for short, column, _i, _n, _f in RETYPED:
        retyped.setdefault(short, []).append(column)
    added = {s: [c[0] for c in cols] for s, cols in ADDED_COLUMNS}
    lines = []
    for t in TABLES:
        cols = []
        for c in t['cols']:
            cols.append("'%s' => ['%s', '%s']" % (c[0], family(c[1], 'mysqli'), family(c[1], 'mssql')))
        fks = ', '.join("'%s' => ['%s', '%s']" % (fn, fc, ref) for fn, fc, ref in t['fks'])
        keys = [k for k in TENANT_KEYS if k[0] == t['short']]
        idx = [n for n, _c in t['tu']] + [k[1] for k in keys] + [n for n, _c, _u, _f in t['idx']] + ['gmf_%s_tenant' % t['short']]
        unique_keys = ', '.join("'%s' => [[%s], [%s]]" % (new, ', '.join("'%s'" % c for c in tenant_key_columns(kc, 'mysqli')), ', '.join("'%s'" % c for c in tenant_key_columns(kc, 'mssql'))) for _s, new, kc, _o in keys)
        retired = ', '.join("'%s'" % old for _s, _n, _c, old in keys)
        lines.append("        '%s' => [\n            'columns' => [%s],\n            'added' => [%s],\n            'retyped' => [%s],\n            'tenant_uq' => %s,\n            'tenant_uq_added' => %s,\n            'foreign_keys' => [%s],\n            'indexes' => [%s],\n            'unique_keys' => [%s],\n            'retired_indexes' => [%s],\n        ]," % (
            t['short'], ', '.join(cols), ', '.join("'%s'" % a for a in added.get(t['short'], [])),
            ', '.join("'%s' => [null, 'char']" % c for c in retyped.get(t['short'], [])),
            'true' if (t['tu'] or keys) else 'false', 'true' if keys else 'false', fks, ', '.join("'%s'" % i for i in idx), unique_keys, retired))
    settings = ', '.join("'%s'" % k for k, _v in SETTINGS)
    return """<?php

namespace Plugin\\Gamification\\Install;

/**
 * GENERATED by tools/gen-schema.py from the same spec as db/<driver>/schema.sql
 * - do not edit by hand. The canonical Gamification schema as data, for
 * SchemaInstaller's checks:
 *
 *   columns       name => [MySQL DATA_TYPE, SQL Server DATA_TYPE]
 *   added         columns added after the table's first release (upgrades
 *                 add them; an existing table may lack only these)
 *   retyped       column => [MySQL, SQL Server] DATA_TYPE an earlier release
 *                 used (null = unchanged); accepted on an existing table
 *                 before the update converts it, never after
 *   tenant_uq     MySQL only: the generated tenant key column
 *                 COALESCE(tenant_id, -1) (STORED for settings / levels,
 *                 VIRTUAL for the grant history tables)
 *   tenant_uq_added  tenant_uq arrived after the table's first release:
 *                 an existing table may lack it until the update adds it
 *   foreign_keys  constraint => [column, referenced table] (always its id)
 *   indexes       index names the table must have
 *   unique_keys   tenant-aware unique index => [MySQL columns, SQL Server
 *                 columns], verified column by column (unique, unfiltered)
 *   retired_indexes  released indexes the update replaces: present before,
 *                 never after
 */
final class CanonicalSchema
{
    public const PREFIX = 'learning_gamification_';

    public const TABLES = [
%s
    ];

    /** Enterprise (tenant_id IS NULL) settings the seed guarantees. */
    public const SEEDED_SETTINGS = [%s];

    /** Default Enterprise level ladder rows (seeded only when there is none). */
    public const SEEDED_LEVELS = %d;
}
""" % ('\n'.join(lines), settings, len(LEVELS))

if __name__ == '__main__':
    root = sys.argv[1]
    for drv in ('mysqli', 'mssql'):
        with open(os.path.join(root, 'db', drv, 'schema.sql'), 'w') as fh:
            fh.write(gen(drv))
        for f in ('install.sql', 'update.sql'):
            with open(os.path.join(root, 'db', drv, f), 'w') as fh:
                fh.write(STUB)
    os.makedirs(os.path.join(root, 'src', 'Install'), exist_ok=True)
    with open(os.path.join(root, 'src', 'Install', 'CanonicalSchema.php'), 'w') as fh:
        fh.write(php_model())
    print(len(TABLES), 'tables')
