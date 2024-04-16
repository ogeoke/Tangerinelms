IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'conference_ConferenceBBB')
BEGIN
    DROP TABLE conference_ConferenceBBB
END;
DELETE FROM conference_room WHERE room_type = 'ConferenceBBB';