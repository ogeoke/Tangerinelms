IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'conference_ConferenceBBB')
BEGIN
    CREATE TABLE conference_ConferenceBBB (
        id bigint NOT NULL PRIMARY KEY,
        idConference bigint NOT NULL DEFAULT 0,
        confkey varchar(255) NULL,
        emailuser varchar(255) NULL,
        displayname varchar(255) NULL,
        audiovideosettings int NULL,
        maxmikes int NULL,
        schedule_info nvarchar(MAX) NOT NULL,
        extra_conf nvarchar(MAX) NOT NULL
    )
    CREATE INDEX idConference ON conference_ConferenceBBB (idConference)
END;
