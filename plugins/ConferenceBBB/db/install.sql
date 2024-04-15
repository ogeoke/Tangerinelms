CREATE TABLE conference_ConferenceBBB (
  id bigint NOT NULL IDENTITY(1,1) PRIMARY KEY,
  idConference bigint NOT NULL DEFAULT '0',
  confkey varchar(255) NULL,
  emailuser varchar(255) NULL,
  displayname varchar(255) NULL,
  audiovideosettings int NULL,
  maxmikes int NULL,
  schedule_info text NOT NULL,
  extra_conf text NOT NULL
);
