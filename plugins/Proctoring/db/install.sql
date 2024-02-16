ALTER TABLE `learning_testtrack` ADD COLUMN IF NOT EXISTS `proctoring_video_path` VARCHAR(255) DEFAULT '' NULL AFTER `suspended_until`;

ALTER TABLE `learning_test` ADD COLUMN IF NOT EXISTS  `enable_proctoring` INT(1) NOT NULL DEFAULT '0' AFTER `gradimento`;