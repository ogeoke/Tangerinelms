-- READ-ONLY diagnostics for the Track_Object::_setCourseCompleted() idTrack collision. No writes.
-- Works on MySQL/MariaDB/SQL Server. Table: learning_commontrack (prefix may differ).

-- 1. idTrack values shared by more than one objectType (collision candidates)
SELECT idTrack, COUNT(DISTINCT objectType) AS types, COUNT(*) AS rows_
FROM learning_commontrack GROUP BY idTrack HAVING COUNT(DISTINCT objectType) > 1;

-- 2. Rows of different type/learner with identical completion timestamps on a shared idTrack (likely clobbered)
SELECT a.idTrack, a.objectType AS type_a, a.idUser AS user_a, b.objectType AS type_b, b.idUser AS user_b,
       a.first_complete, a.last_complete
FROM learning_commontrack a
JOIN learning_commontrack b ON a.idTrack = b.idTrack AND a.id < b.id
 AND (a.objectType <> b.objectType OR a.idUser <> b.idUser)
 AND a.last_complete = b.last_complete AND a.last_complete IS NOT NULL;

-- 3. Completed/passed tracks with no first_complete
SELECT * FROM learning_commontrack WHERE status IN ('completed','passed') AND first_complete IS NULL;

-- 4. Not completed but carrying completion dates, or first_complete later than last_complete
SELECT * FROM learning_commontrack WHERE status NOT IN ('completed','passed') AND last_complete IS NOT NULL;
SELECT * FROM learning_commontrack WHERE first_complete > last_complete;

-- 5. Completion dates earlier than the user's first attempt (impossible for a genuine completion)
SELECT * FROM learning_commontrack WHERE first_complete IS NOT NULL AND firstAttempt IS NOT NULL AND first_complete < firstAttempt;
