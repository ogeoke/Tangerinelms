-- Doctrine Migration File Generated on 2023-11-13 18:18:30

-- Version Formalms\Migrations\Version20220815000001
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
CREATE TABLE IF NOT EXISTS `core_admin_course` (
            `idst_user` int(11) NOT NULL DEFAULT '0',
            `type_of_entry` varchar(50) NOT NULL DEFAULT '',
            `id_entry` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst_user`,`type_of_entry`,`id_entry`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_admin_tree` (
            `idst` varchar(11) NOT NULL DEFAULT '',
            `idstAdmin` varchar(11) NOT NULL DEFAULT '',
            PRIMARY KEY (`idst`,`idstAdmin`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_calendar` (
            `id` bigint(20) NOT NULL AUTO_INCREMENT,
            `class` varchar(30) DEFAULT NULL,
            `create_date` datetime DEFAULT NULL,
            `start_date` datetime DEFAULT NULL,
            `end_date` datetime DEFAULT NULL,
            `title` varchar(255) DEFAULT NULL,
            `description` text,
            `private` varchar(2) DEFAULT NULL,
            `category` varchar(255) DEFAULT NULL,
            `type` bigint(20) DEFAULT NULL,
            `visibility_rules` tinytext,
            `_owner` int(11) DEFAULT NULL,
            `_day` smallint(2) DEFAULT NULL,
            `_month` smallint(2) DEFAULT NULL,
            `_year` smallint(4) DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_code` (
            `code` varchar(255) NOT NULL DEFAULT '',
            `idCodeGroup` int(11) NOT NULL DEFAULT '0',
            `used` tinyint(1) NOT NULL DEFAULT '0',
            `idUser` int(11) DEFAULT NULL,
            `unlimitedUse` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_code_association` (
            `code` varchar(255) NOT NULL DEFAULT '',
            `idUser` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`code`,`idUser`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_code_course` (
            `idCodeGroup` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCodeGroup`,`idCourse`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_code_groups` (
            `idCodeGroup` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` longtext NOT NULL,
            PRIMARY KEY (`idCodeGroup`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_code_org` (
            `idCodeGroup` int(11) NOT NULL DEFAULT '0',
            `idOrg` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCodeGroup`,`idOrg`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_connection` (
            `name` varchar(50) NOT NULL DEFAULT '',
            `description` varchar(255) DEFAULT NULL,
            `type` varchar(50) NOT NULL DEFAULT '',
            `params` text,
            PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_connector` (
            `type` varchar(25) NOT NULL DEFAULT '',
            `file` varchar(255) NOT NULL DEFAULT '',
            `class` varchar(50) NOT NULL DEFAULT '',
            PRIMARY KEY (`type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_country` (
            `id_country` int(11) NOT NULL AUTO_INCREMENT,
            `name_country` varchar(64) NOT NULL DEFAULT '',
            `iso_code_country` varchar(3) NOT NULL DEFAULT '',
            `id_zone` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_country`),
            KEY `IDX_COUNTRIES_NAME` (`name_country`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_country` (`id_country`, `name_country`, `iso_code_country`, `id_zone`) VALUES
            (1, 'AFGHANISTAN', 'AF', 0),
            (2, 'ALAND ISLANDS', 'AX', 0),
            (3, 'ALBANIA', 'AL', 0),
            (4, 'ALGERIA', 'DZ', 0),
            (5, 'AMERICAN SAMOA', 'AS', 0),
            (6, 'ANDORRA', 'AD', 0),
            (7, 'ANGOLA', 'AO', 0),
            (8, 'ANGUILLA', 'AI', 0),
            (9, 'ANTARCTICA', 'AQ', 0),
            (10, 'ANTIGUA AND BARBUDA', 'AG', 0),
            (11, 'ARGENTINA', 'AR', 0),
            (12, 'ARMENIA', 'AM', 0),
            (13, 'ARUBA', 'AW', 0),
            (14, 'AUSTRALIA', 'AU', 0),
            (15, 'AUSTRIA', 'AT', 0),
            (16, 'AZERBAIJAN', 'AZ', 0),
            (17, 'BAHAMAS', 'BS', 0),
            (18, 'BAHRAIN', 'BH', 0),
            (19, 'BANGLADESH', 'BD', 0),
            (20, 'BARBADOS', 'BB', 0),
            (21, 'BELARUS', 'BY', 0),
            (22, 'BELGIUM', 'BE', 0),
            (23, 'BELIZE', 'BZ', 0),
            (24, 'BENIN', 'BJ', 0),
            (25, 'BERMUDA', 'BM', 0),
            (26, 'BHUTAN', 'BT', 0),
            (27, 'BOLIVIA', 'BO', 0),
            (28, 'BOSNIA AND HERZEGOVINA', 'BA', 0),
            (29, 'BOTSWANA', 'BW', 0),
            (30, 'BOUVET ISLAND', 'BV', 0),
            (31, 'BRAZIL', 'BR', 0),
            (32, 'BRITISH INDIAN OCEAN TERRITORY', 'IO', 0),
            (33, 'BRUNEI DARUSSALAM', 'BN', 0),
            (34, 'BULGARIA', 'BG', 0),
            (35, 'BURKINA FASO', 'BF', 0),
            (36, 'BURUNDI', 'BI', 0),
            (37, 'CAMBODIA', 'KH', 0),
            (38, 'CAMEROON', 'CM', 0),
            (39, 'CANADA', 'CA', 0),
            (40, 'CAPE VERDE', 'CV', 0),
            (41, 'CAYMAN ISLANDS', 'KY', 0),
            (42, 'CENTRAL AFRICAN REPUBLIC', 'CF', 0),
            (43, 'CHAD', 'TD', 0),
            (44, 'CHILE', 'CL', 0),
            (45, 'CHINA', 'CN', 0),
            (46, 'CHRISTMAS ISLAND', 'CX', 0),
            (47, 'COCOS (KEELING) ISLANDS', 'CC', 0),
            (48, 'COLOMBIA', 'CO', 0),
            (49, 'COMOROS', 'KM', 0),
            (50, 'CONGO', 'CG', 0),
            (51, 'CONGO, THE DEMOCRATIC REPUBLIC OF THE', 'CD', 0),
            (52, 'COOK ISLANDS', 'CK', 0),
            (53, 'COSTA RICA', 'CR', 0),
            (54, 'IVORY COAST', 'CI', 0),
            (55, 'CROATIA', 'HR', 0),
            (56, 'CUBA', 'CU', 0),
            (57, 'CYPRUS', 'CY', 0),
            (58, 'CZECH REPUBLIC', 'CZ', 0),
            (59, 'DENMARK', 'DK', 0),
            (60, 'DJIBOUTI', 'DJ', 0),
            (61, 'DOMINICA', 'DM', 0),
            (62, 'DOMINICAN REPUBLIC', 'DO', 0),
            (63, 'ECUADOR', 'EC', 0),
            (64, 'EGYPT', 'EG', 0),
            (65, 'EL SALVADOR', 'SV', 0),
            (66, 'EQUATORIAL GUINEA', 'GQ', 0),
            (67, 'ERITREA', 'ER', 0),
            (68, 'ESTONIA', 'EE', 0),
            (69, 'ETHIOPIA', 'ET', 0),
            (70, 'FALKLAND ISLANDS (MALVINAS)', 'FK', 0),
            (71, 'FAROE ISLANDS', 'FO', 0),
            (72, 'FIJI', 'FJ', 0),
            (73, 'FINLAND', 'FI', 0),
            (74, 'FRANCE', 'FR', 0),
            (75, 'FRENCH GUIANA', 'GF', 0),
            (76, 'FRENCH POLYNESIA', 'PF', 0),
            (77, 'FRENCH SOUTHERN TERRITORIES', 'TF', 0),
            (78, 'GABON', 'GA', 0),
            (79, 'GAMBIA', 'GM', 0),
            (80, 'GEORGIA', 'GE', 0),
            (81, 'GERMANY', 'DE', 0),
            (82, 'GHANA', 'GH', 0),
            (83, 'GIBRALTAR', 'GI', 0),
            (84, 'GREECE', 'GR', 0),
            (85, 'GREENLAND', 'GL', 0),
            (86, 'GRENADA', 'GD', 0),
            (87, 'GUADELOUPE', 'GP', 0),
            (88, 'GUAM', 'GU', 0),
            (89, 'GUATEMALA', 'GT', 0),
            (90, 'GUERNSEY', 'GG', 0),
            (91, 'GUINEA', 'GN', 0),
            (92, 'GUINEA-BISSAU', 'GW', 0),
            (93, 'GUYANA', 'GY', 0),
            (94, 'HAITI', 'HT', 0),
            (95, 'HEARD ISLAND AND MCDONALD ISLANDS', 'HM', 0),
            (96, 'HONDURAS', 'HN', 0),
            (97, 'HONG KONG', 'HK', 0),
            (98, 'HUNGARY', 'HU', 0),
            (99, 'ICELAND', 'IS', 0),
            (100, 'INDIA', 'IN', 0),
            (101, 'INDONESIA', 'ID', 0),
            (102, 'IRAN', 'IR', 0),
            (103, 'IRAQ', 'IQ', 0),
            (104, 'IRELAND', 'IE', 0),
            (105, 'ISLE OF MAN', 'IM', 0),
            (106, 'ISRAEL', 'IL', 0),
            (107, 'ITALY', 'IT', 0),
            (108, 'JAMAICA', 'JM', 0),
            (109, 'JAPAN', 'JP', 0),
            (110, 'JERSEY', 'JE', 0),
            (111, 'JORDAN', 'JO', 0),
            (112, 'KAZAKHSTAN', 'KZ', 0),
            (113, 'KENYA', 'KE', 0),
            (114, 'KIRIBATI', 'KI', 0),
            (115, 'KOREA, DEMOCRATIC PEOPLE''S REPUBLIC OF', 'KP', 0),
            (116, 'KOREA, REPUBLIC OF', 'KR', 0),
            (117, 'KUWAIT', 'KW', 0),
            (118, 'KYRGYZSTAN', 'KG', 0),
            (119, 'LAO PEOPLE''S DEMOCRATIC REPUBLIC', 'LA', 0),
            (120, 'LATVIA', 'LV', 0),
            (121, 'LEBANON', 'LB', 0),
            (122, 'LESOTHO', 'LS', 0),
            (123, 'LIBERIA', 'LR', 0),
            (124, 'LIBYAN ARAB JAMAHIRIYA', 'LY', 0),
            (125, 'LIECHTENSTEIN', 'LI', 0),
            (126, 'LITHUANIA', 'LT', 0),
            (127, 'LUXEMBOURG', 'LU', 0),
            (128, 'MACAO', 'MO', 0),
            (129, 'MACEDONIA, THE FORMER YUGOSLAV REPUBLIC OF', 'MK', 0),
            (130, 'MADAGASCAR', 'MG', 0),
            (131, 'MALAWI', 'MW', 0),
            (132, 'MALAYSIA', 'MY', 0),
            (133, 'MALDIVES', 'MV', 0),
            (134, 'MALI', 'ML', 0),
            (135, 'MALTA', 'MT', 0),
            (136, 'MARSHALL ISLANDS', 'MH', 0),
            (137, 'MARTINIQUE', 'MQ', 0),
            (138, 'MAURITANIA', 'MR', 0),
            (139, 'MAURITIUS', 'MU', 0),
            (140, 'MAYOTTE', 'YT', 0),
            (141, 'MEXICO', 'MX', 0),
            (142, 'MICRONESIA, FEDERATED STATES OF', 'FM', 0),
            (143, 'MOLDOVA, REPUBLIC OF', 'MD', 0),
            (144, 'MONACO', 'MC', 0),
            (145, 'MONGOLIA', 'MN', 0),
            (146, 'MONTENEGRO', 'ME', 0),
            (147, 'MONTSERRAT', 'MS', 0),
            (148, 'MOROCCO', 'MA', 0),
            (149, 'MOZAMBIQUE', 'MZ', 0),
            (150, 'MYANMAR', 'MM', 0),
            (151, 'NAMIBIA', 'NA', 0),
            (152, 'NAURU', 'NR', 0),
            (153, 'NEPAL', 'NP', 0),
            (154, 'NETHERLANDS', 'NL', 0),
            (155, 'NETHERLANDS ANTILLES', 'AN', 0),
            (156, 'NEW CALEDONIA', 'NC', 0),
            (157, 'NEW ZEALAND', 'NZ', 0),
            (158, 'NICARAGUA', 'NI', 0),
            (159, 'NIGER', 'NE', 0),
            (160, 'NIGERIA', 'NG', 0),
            (161, 'NIUE', 'NU', 0),
            (162, 'NORFOLK ISLAND', 'NF', 0),
            (163, 'NORTHERN MARIANA ISLANDS', 'MP', 0),
            (164, 'NORWAY', 'NO', 0),
            (165, 'OMAN', 'OM', 0),
            (166, 'PAKISTAN', 'PK', 0),
            (167, 'PALAU', 'PW', 0),
            (168, 'PALESTINIAN TERRITORY, OCCUPIED', 'PS', 0),
            (169, 'PANAMA', 'PA', 0),
            (170, 'PAPUA NEW GUINEA', 'PG', 0),
            (171, 'PARAGUAY', 'PY', 0),
            (172, 'PERU', 'PE', 0),
            (173, 'PHILIPPINES', 'PH', 0),
            (174, 'PITCAIRN', 'PN', 0),
            (175, 'POLAND', 'PL', 0),
            (176, 'PORTUGAL', 'PT', 0),
            (177, 'PUERTO RICO', 'PR', 0),
            (178, 'QATAR', 'QA', 0),
            (179, 'Reunion', 'RE', 0),
            (180, 'ROMANIA', 'RO', 0),
            (181, 'RUSSIAN FEDERATION', 'RU', 0),
            (182, 'RWANDA', 'RW', 0),
            (183, 'SAINT HELENA', 'SH', 0),
            (184, 'SAINT KITTS AND NEVIS', 'KN', 0),
            (185, 'SAINT LUCIA', 'LC', 0),
            (186, 'SAINT PIERRE AND MIQUELON', 'PM', 0),
            (187, 'SAINT VINCENT AND THE GRENADINES', 'VC', 0),
            (188, 'SAMOA', 'WS', 0),
            (189, 'SAN MARINO', 'SM', 0),
            (190, 'SAO TOME AND PRINCIPE', 'ST', 0),
            (191, 'SAUDI ARABIA', 'SA', 0),
            (192, 'SENEGAL', 'SN', 0),
            (193, 'SERBIA', 'RS', 0),
            (194, 'SEYCHELLES', 'SC', 0),
            (195, 'SIERRA LEONE', 'SL', 0),
            (196, 'SINGAPORE', 'SG', 0),
            (197, 'SLOVAKIA', 'SK', 0),
            (198, 'SLOVENIA', 'SI', 0),
            (199, 'SOLOMON ISLANDS', 'SB', 0),
            (200, 'SOMALIA', 'SO', 0),
            (201, 'SOUTH AFRICA', 'ZA', 0),
            (202, 'SOUTH GEORGIA AND THE SOUTH SANDWICH ISLANDS', 'GS', 0),
            (203, 'SPAIN', 'ES', 0),
            (204, 'SRI LANKA', 'LK', 0),
            (205, 'SUDAN', 'SD', 0),
            (206, 'SURINAME', 'SR', 0),
            (207, 'SVALBARD AND JAN MAYEN', 'SJ', 0),
            (208, 'SWAZILAND', 'SZ', 0),
            (209, 'SWEDEN', 'SE', 0),
            (210, 'SWITZERLAND', 'CH', 0),
            (211, 'SYRIAN ARAB REPUBLIC', 'SY', 0),
            (212, 'TAIWAN, PROVINCE OF CHINA', 'TW', 0),
            (213, 'TAJIKISTAN', 'TJ', 0),
            (214, 'TANZANIA, UNITED REPUBLIC OF', 'TZ', 0),
            (215, 'THAILAND', 'TH', 0),
            (216, 'TIMOR-LESTE', 'TL', 0),
            (217, 'TOGO', 'TG', 0),
            (218, 'TOKELAU', 'TK', 0),
            (219, 'TONGA', 'TO', 0),
            (220, 'TRINIDAD AND TOBAGO', 'TT', 0),
            (221, 'TUNISIA', 'TN', 0),
            (222, 'TURKEY', 'TR', 0),
            (223, 'TURKMENISTAN', 'TM', 0),
            (224, 'TURKS AND CAICOS ISLANDS', 'TC', 0),
            (225, 'TUVALU', 'TV', 0),
            (226, 'UGANDA', 'UG', 0),
            (227, 'UKRAINE', 'UA', 0),
            (228, 'UNITED ARAB EMIRATES', 'AE', 0),
            (229, 'UNITED KINGDOM', 'GB', 0),
            (230, 'UNITED STATES', 'US', 0),
            (231, 'UNITED STATES MINOR OUTLYING ISLANDS', 'UM', 0),
            (232, 'URUGUAY', 'UY', 0),
            (233, 'UZBEKISTAN', 'UZ', 0),
            (234, 'VANUATU', 'VU', 0),
            (235, 'VATICAN CITY STATE', 'VA', 0),
            (236, 'VENEZUELA', 'VE', 0),
            (237, 'VIET NAM', 'VN', 0),
            (238, 'VIRGIN ISLANDS, BRITISH', 'VG', 0),
            (239, 'VIRGIN ISLANDS, U.S.', 'VI', 0),
            (240, 'WALLIS AND FUTUNA', 'WF', 0),
            (241, 'WESTERN SAHARA', 'EH', 0),
            (242, 'YEMEN', 'YE', 0),
            (243, 'ZAMBIA', 'ZM', 0),
            (244, 'ZIMBABWE', 'ZW', 0);
CREATE TABLE IF NOT EXISTS `core_customfield` (
            `id_field` int(11) NOT NULL AUTO_INCREMENT,
            `code` varchar(255) NOT NULL DEFAULT '',
            `type_field` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(5) NOT NULL DEFAULT '0',
            `show_on_platform` varchar(255) NOT NULL DEFAULT 'framework,',
            `use_multilang` tinyint(1) NOT NULL DEFAULT '0',
            `area_code` varchar(255) NOT NULL,
            PRIMARY KEY (`id_field`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_customfield_area` (
            `area_code` varchar(255) NOT NULL DEFAULT '',
            `area_name` varchar(255) NOT NULL DEFAULT '',
            `area_table` varchar(255) NOT NULL DEFAULT '',
            `area_field` varchar(255) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_customfield_area` (`area_code`, `area_name`, `area_table`, `area_field`) VALUES('LO_TEST', 'Learning Object Test', '%lms_testquest', 'idQuest');
INSERT INTO `core_customfield_area` (`area_code`, `area_name`, `area_table`, `area_field`) VALUES('COURSE', 'Course', '%lms_course', 'idCourse');;
INSERT INTO `core_customfield_area` (`area_code`, `area_name`, `area_table`, `area_field`) VALUES('COURSE_EDITION', 'Course Edition', '%lms_course_editions', 'id_edition');
INSERT INTO `core_customfield_area` (`area_code`, `area_name`, `area_table`, `area_field`) VALUES('ORG_CHART', 'Org Chart Tree', 'core_org_chart_tree', 'idOrg');
INSERT INTO `core_customfield_area` (`area_code`, `area_name`, `area_table`, `area_field`) VALUES('LO_OBJECT', 'Learning Object', 'learning_organization', 'idOrg');
CREATE TABLE IF NOT EXISTS `core_customfield_entry` (
            `id_field` varchar(11) NOT NULL DEFAULT '',
            `id_obj` int(11) NOT NULL DEFAULT '0',
            `obj_entry` text NOT NULL,
            PRIMARY KEY (`id_field`,`id_obj`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_customfield_lang` (
            `id_field` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `translation` varchar(255) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_customfield_son` (
            `id_field_son` int(11) NOT NULL AUTO_INCREMENT,
            `code` varchar(255) NOT NULL DEFAULT '',
            `id_field` int(11) NOT NULL DEFAULT '0',
            `sequence` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_field_son`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_customfield_son_lang` (
            `id_field_son` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `translation` varchar(255) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_customfield_type` (
            `type_field` varchar(255) NOT NULL DEFAULT '',
            `type_file` varchar(255) NOT NULL DEFAULT '',
            `type_class` varchar(255) NOT NULL DEFAULT '',
            `type_category` varchar(255) NOT NULL DEFAULT 'standard',
            PRIMARY KEY (`type_field`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_customfield_type` (`type_field`, `type_file`, `type_class`, `type_category`) VALUES('dropdown', 'class.dropdown.php', 'Field_Dropdown', 'standard');
INSERT INTO `core_customfield_type` (`type_field`, `type_file`, `type_class`, `type_category`) VALUES('textfield', 'class.textfield.php', 'Field_Textfield', 'standard');
CREATE TABLE IF NOT EXISTS `core_db_upgrades` (
            `script_id` int(11) NOT NULL AUTO_INCREMENT,
            `script_name` varchar(255) NOT NULL,
            `script_description` text,
            `script_version` varchar(255) DEFAULT NULL,
            `core_version` varchar(255) DEFAULT NULL,
            `creation_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `execution_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`script_id`)
          ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_db_upgrades` (`script_id`, `script_name`, `script_description`, `script_version`, `core_version`, `creation_date`, `execution_date`) VALUES(1, 'add_log_db_upgrades.sql', 'Creazione tabella di log per script update db', '1.0', '2.0', '2016-10-06 08:47:53', '2016-10-06 08:47:53');
CREATE TABLE IF NOT EXISTS `core_deleted_user` (
            `id_deletion` int(11) NOT NULL AUTO_INCREMENT,
            `idst` int(11) NOT NULL DEFAULT '0',
            `userid` varchar(255) NOT NULL DEFAULT '',
            `firstname` varchar(255) NOT NULL DEFAULT '',
            `lastname` varchar(255) NOT NULL DEFAULT '',
            `pass` varchar(50) NOT NULL DEFAULT '',
            `email` varchar(255) NOT NULL DEFAULT '',
            `photo` varchar(255) NOT NULL DEFAULT '',
            `avatar` varchar(255) NOT NULL DEFAULT '',
            `signature` text NOT NULL,
            `level` int(11) NOT NULL DEFAULT '0',
            `lastenter` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `valid` tinyint(1) NOT NULL DEFAULT '0',
            `pwd_expire_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `register_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `deletion_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `deleted_by` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_deletion`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_event` (
            `idEvent` int(11) NOT NULL AUTO_INCREMENT,
            `idClass` int(11) NOT NULL DEFAULT '0',
            `module` varchar(50) NOT NULL DEFAULT '',
            `section` varchar(50) NOT NULL DEFAULT '',
            `priority` smallint(1) unsigned NOT NULL DEFAULT '1289',
            `description` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idEvent`),
            KEY `idClass` (`idClass`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_event_class` (
        `idClass` int(11) NOT NULL AUTO_INCREMENT,
        `class` varchar(50) NOT NULL DEFAULT '',
        `platform` varchar(50) NOT NULL DEFAULT '',
        `description` varchar(255) DEFAULT NULL,
        PRIMARY KEY (`idClass`),
        UNIQUE KEY `class_2` (`class`),
        KEY `class` (`class`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_event_class` (`idClass`, `class`, `platform`, `description`) VALUES
            (1, 'UserNew', 'framework', ''),
            (2, 'UserMod', 'framework', ''),
            (3, 'UserDel', 'framework', ''),
            (4, 'UserNewModerated', 'framework', ''),
            (5, 'UserGroupModerated', 'framework', ''),
            (6, 'UserGroupInsert', 'framework', ''),
            (7, 'UserGroupRemove', 'framework', ''),
            (8, 'UserCourseInsertModerate', 'lms-a', ''),
            (9, 'UserCourseInserted', 'lms-a', ''),
            (10, 'UserCourseRemoved', 'lms-a', ''),
            (11, 'UserCourseLevelChanged', 'lms-a', ''),
            (12, 'UserCourseEnded', 'lms-a', ''),
            (13, 'CoursePorpModified', 'lms-a', ''),
            (14, 'AdviceNew', 'lms', ''),
            (15, 'MsgNewReceived', 'lms', ''),
            (16, 'ForumNewCategory', 'lms', ''),
            (17, 'ForumNewThread', 'lms', ''),
            (18, 'ForumNewResponse', 'lms', ''),
            (19, 'UserCourseRemovedModerate', 'lms-a', ''),
            (38, 'UserApproved', 'framework', ''),
            (39, 'UserCourseBuy', 'lms', ''),
            (40, 'SettingUpdate', 'framework', ''),
            (41, 'UserNewWaiting', 'framework', ''),
            (42, 'UserNewApi', 'framework', ''),
            (43, 'UserCourseInsertedApi', 'lms-a', ''),
            (44, 'UserCourseInsertedModerators', 'lms-a', ''),
            (45, 'UserCourseSuspendedSuperAdmin', 'framework', ''),
            (46, 'UserRegistrationSuperadmins', 'lms-a', ''),
            (50, 'UserCourseInsertOverbooking', 'lms-a', ''),
            (51, 'PurchaseCourse', 'lms', '');
CREATE TABLE IF NOT EXISTS `core_event_consumer` (
            `idConsumer` int(11) NOT NULL AUTO_INCREMENT,
            `consumer_class` varchar(50) NOT NULL DEFAULT '',
            `consumer_file` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idConsumer`),
            UNIQUE KEY `consumer_class` (`consumer_class`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 COMMENT='Table of consumer with PHP classes and files';
INSERT INTO `core_event_consumer` (`idConsumer`, `consumer_class`, `consumer_file`) VALUES
                (1, 'Tangerine365UserNotifier', '/lib/lib.usernotifier.php'),
                (2, 'Tangerine365CourseNotifier', '/lib/lib.coursenotifier.php'),
                (3, 'Tangerine365OrgchartNotifier', '/lib/lib.orgchartnotifier.php'),
                (5, 'Tangerine365SettingNotifier', '/lib/lib.settingnotifier.php');
CREATE TABLE IF NOT EXISTS `core_event_consumer_class` (
                `idConsumer` int(11) NOT NULL DEFAULT '0',
                `idClass` int(11) NOT NULL DEFAULT '0',
                PRIMARY KEY (`idConsumer`,`idClass`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='n:m relation from consumers and event''s classes';
INSERT INTO `core_event_consumer_class` (`idConsumer`, `idClass`) VALUES
                (1, 1),
                (1, 2),
                (1, 3),
                (1, 4),
                (1, 5),
                (1, 6),
                (1, 7),
                (1, 8),
                (1, 9),
                (1, 10),
                (1, 11),
                (1, 12),
                (1, 13),
                (1, 14),
                (1, 15),
                (1, 16),
                (1, 17),
                (1, 18),
                (1, 19),
                (1, 38),
                (1, 39),
                (1, 41),
                (2, 3),
                (3, 3),
                (5, 40),
                (1, 42),
                (1, 43),
                (1, 44),
                (1, 45),
                (1, 46),
                (1, 50),
                (1, 51);
CREATE TABLE IF NOT EXISTS `core_event_manager` (
            `idEventMgr` int(11) NOT NULL AUTO_INCREMENT,
            `idClass` int(11) NOT NULL DEFAULT '0',
            `permission` enum('not_used','mandatory') NOT NULL DEFAULT 'not_used',
            `channel` set('email','sms') NOT NULL DEFAULT 'email',
            `recipients` varchar(255) NOT NULL DEFAULT '',
            `show_level` set('godadmin','admin','user') NOT NULL DEFAULT '',
            PRIMARY KEY (`idEventMgr`),
            UNIQUE KEY `idClass` (`idClass`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_event_manager` (`idEventMgr`, `idClass`, `permission`, `channel`, `recipients`, `show_level`) VALUES
                (1, 1, 'mandatory', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (2, 2, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (3, 3, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (4, 4, 'not_used', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'),
                (5, 5, 'not_used', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'),
                (6, 6, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (7, 7, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (8, 8, 'not_used', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'),
                (9, 9, 'not_used', 'email', '_EVENT_RECIPIENTS_TEACHER', 'godadmin,admin,user'),
                (10, 10, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (11, 11, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (12, 12, 'mandatory', 'email', '_EVENT_RECIPIENTS_TEACHER', 'godadmin,admin,user'),
                (13, 13, 'not_used', 'email', '_EVENT_RECIPIENTS_TEACHER_GOD', 'godadmin,admin,user'),
                (14, 14, 'not_used', 'email', '_ALL', 'godadmin,admin,user'),
                (15, 15, 'not_used', 'email', '_ALL', 'godadmin,admin,user'),
                (16, 16, 'not_used', 'email', '_ALL', 'godadmin,admin,user'),
                (17, 17, 'not_used', 'email', '_ALL', 'godadmin,admin,user'),
                (18, 18, 'not_used', 'email', '_ALL', 'godadmin,admin,user'),
                (19, 19, 'not_used', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'),
                (38, 38, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (39, 39, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (41, 41, 'mandatory', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'godadmin,admin'),
                (42, 42, 'mandatory', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (43, 43, 'not_used', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user'),
                (44, 44, 'not_used', 'email', '_EVENT_RECIPIENTS_TEACHER', 'admin'),
                (45, 45, 'not_used', 'email', '_EVENT_RECIPIENTS_TEACHER_GOD', 'godadmin,admin,user'),
                (46, 46, 'not_used', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'admin'),
                (50, 50, 'mandatory', 'email', '_EVENT_RECIPIENTS_MODERATORS_GOD', 'admin'),
                (51, 51, 'mandatory', 'email', '_EVENT_RECIPIENTS_USER', 'godadmin,admin,user');
CREATE TABLE IF NOT EXISTS `core_event_property` (
            `idEvent` int(11) NOT NULL DEFAULT '0',
            `property_name` varchar(50) NOT NULL DEFAULT '',
            `property_value` text NOT NULL,
            `property_date` date NOT NULL DEFAULT '0000-00-00',
            PRIMARY KEY (`idEvent`,`property_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_event_user` (
            `idEventMgr` int(11) NOT NULL DEFAULT '0',
            `idst` int(11) NOT NULL DEFAULT '0',
            `channel` set('email','sms') NOT NULL DEFAULT '',
            PRIMARY KEY (`idEventMgr`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_field` (
        `idField` int(11) NOT NULL AUTO_INCREMENT,
        `id_common` int(11) NOT NULL DEFAULT '0',
        `type_field` varchar(255) NOT NULL DEFAULT '',
        `lang_code` varchar(255) NOT NULL DEFAULT '',
        `translation` varchar(255) NOT NULL DEFAULT '',
        `sequence` int(5) NOT NULL DEFAULT '0',
        `show_on_platform` varchar(255) NOT NULL DEFAULT 'framework,',
        `use_multilang` tinyint(1) NOT NULL DEFAULT '0',
        PRIMARY KEY (`idField`),
        KEY `id_common` (`id_common`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_field_son` (
        `idSon` int(11) NOT NULL AUTO_INCREMENT,
        `idField` int(11) NOT NULL DEFAULT '0',
        `id_common_son` int(11) NOT NULL DEFAULT '0',
        `lang_code` varchar(50) NOT NULL DEFAULT '',
        `translation` varchar(255) NOT NULL DEFAULT '',
        `sequence` int(11) NOT NULL DEFAULT '0',
        PRIMARY KEY (`idSon`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_field_type` (
        `type_field` varchar(255) NOT NULL DEFAULT '',
        `type_file` varchar(255) NOT NULL DEFAULT '',
        `type_class` varchar(255) NOT NULL DEFAULT '',
        `type_category` varchar(255) NOT NULL DEFAULT 'standard',
        PRIMARY KEY (`type_field`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_field_type` (`type_field`, `type_file`, `type_class`, `type_category`) VALUES
            ('codicefiscale', 'class.cf.php', 'Field_Cf', 'standard'),
            ('date', 'class.date.php', 'Field_Date', 'standard'),
            ('dropdown', 'class.dropdown.php', 'Field_Dropdown', 'standard'),
            ('freetext', 'class.freetext.php', 'Field_Freetext', 'standard'),
            ('textfield', 'class.textfield.php', 'Field_Textfield', 'standard'),
            ('upload', 'class.upload.php', 'Field_Upload', 'standard'),
            ('yesno', 'class.yesno.php', 'Field_Yesno', 'standard'),
            ('country',  'class.country.php',  'Field_Country',  'standard'),
            ('textlabel', 'class.label.php', 'Field_Textlabel', 'standard');
CREATE TABLE IF NOT EXISTS `core_field_userentry` (
            `id_common` int(11) NOT NULL DEFAULT '0',
            `id_common_son` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `user_entry` text NOT NULL,
            PRIMARY KEY (`id_common`,`id_common_son`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_fncrole` (
            `id_fncrole` int(10) unsigned NOT NULL DEFAULT '0',
            `id_group` int(10) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_fncrole`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_fncrole_competence` (
            `id_fncrole` int(10) unsigned NOT NULL DEFAULT '0',
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `score` int(10) unsigned NOT NULL DEFAULT '0',
            `expiration` int(10) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_fncrole`,`id_competence`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_fncrole_group` (
        `id_group` int(10) unsigned NOT NULL AUTO_INCREMENT,
        PRIMARY KEY (`id_group`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_fncrole_group_lang` (
            `id_group` int(10) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`id_group`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_fncrole_lang` (
            `id_fncrole` int(10) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`id_fncrole`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_group` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `groupid` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `hidden` enum('true','false') NOT NULL DEFAULT 'false',
            `type` enum('free','moderate','private','invisible','course','company') NOT NULL DEFAULT 'free',
            `show_on_platform` text NOT NULL,
            PRIMARY KEY (`idst`),
            UNIQUE KEY `groupid` (`groupid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_group` (`idst`, `groupid`, `description`, `hidden`, `type`, `show_on_platform`) VALUES
            (1, '/oc_0', 'Root of organization chart', 'true', 'free', ''),
            (2, '/ocd_0', 'Root of organization chart and descendants', 'true', 'free', ''),
            (3, '/framework/level/godadmin', 'Group of godadmins', 'true', 'free', ''),
            (4, '/framework/level/admin', 'Group of administrators', 'true', 'free', ''),
            (6, '/framework/level/user', 'Group of normal users', 'true', 'free', ''),
            (301, '/lms/custom/1/7', 'for custom lms menu', 'true', 'free', ''),
            (302, '/lms/custom/1/6', 'for custom lms menu', 'true', 'free', ''),
            (303, '/lms/custom/1/5', 'for custom lms menu', 'true', 'free', ''),
            (304, '/lms/custom/1/4', 'for custom lms menu', 'true', 'free', ''),
            (305, '/lms/custom/1/3', 'for custom lms menu', 'true', 'free', ''),
            (306, '/lms/custom/1/2', 'for custom lms menu', 'true', 'free', ''),
            (307, '/lms/custom/1/1', 'for custom lms menu', 'true', 'free', '');
CREATE TABLE IF NOT EXISTS `core_group_fields` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `id_field` int(11) NOT NULL DEFAULT '0',
            `mandatory` enum('true','false') NOT NULL DEFAULT 'false',
            `useraccess` enum('noaccess','readonly','readwrite') NOT NULL DEFAULT 'readonly',
            `user_inherit` tinyint(1) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst`,`id_field`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_group_members` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `idstMember` int(11) NOT NULL DEFAULT '0',
            `filter` varchar(50) NOT NULL DEFAULT '',
            PRIMARY KEY (`idst`,`idstMember`),
            KEY `idstMember` (`idstMember`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_group_user_waiting` (
            `idst_group` int(11) NOT NULL DEFAULT '0',
            `idst_user` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst_group`,`idst_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_hteditor` (
            `hteditor` varchar(255) NOT NULL DEFAULT '',
            `hteditorname` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`hteditor`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_hteditor` (`hteditor`, `hteditorname`) VALUES
            ('textarea', '_TEXTAREA'),
            ('tinymce', '_TINYMCE'),
            ('yui', '_YUI');
CREATE TABLE IF NOT EXISTS `core_lang_language` (
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `lang_description` varchar(255) NOT NULL DEFAULT '',
            `lang_browsercode` varchar(50) NOT NULL DEFAULT '',
            `lang_direction` enum('ltr','rtl') NOT NULL DEFAULT 'ltr',
            PRIMARY KEY (`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_lang_text` (
            `id_text` int(11) NOT NULL AUTO_INCREMENT,
            `text_key` varchar(50) NOT NULL DEFAULT '',
            `text_module` varchar(50) NOT NULL DEFAULT '',
            `text_attributes` set('accessibility','sms','email') NOT NULL DEFAULT '',
            `plugin_id` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id_text`),
            UNIQUE KEY `text_key` (`text_key`,`text_module`, `plugin_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_lang_translation` (
            `id_text` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `translation_text` text,
            `save_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_text`,`lang_code`),
            KEY `lang_code` (`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_menu` (
            `idMenu` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `image` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `is_active` enum('true','false') NOT NULL DEFAULT 'true',
            `collapse` enum('true','false') NOT NULL DEFAULT 'true',
            `idParent` int(11) DEFAULT NULL,
            `idPlugin` int(11) DEFAULT NULL,
            `of_platform` varchar(255) NOT NULL DEFAULT 'framework',
            PRIMARY KEY (`idMenu`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(1, '_USER_MANAGMENT', '<i class="fa fa-users fa-fw"></i>', 1, 'true', 'true', NULL, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(2, '_FIRST_LINE_lms', ' <i class="fa fa-graduation-cap" aria-hidden="true"></i>', 2, 'true', 'true', NULL, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(3, '_CONTENTS', '<i class="fa fa-clipboard fa-fw"></i>', 3, 'true', 'true', NULL, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(4, '_REPORT', '<i class="fa fa-bar-chart-o fa-fw"></i>', 4, 'true', 'true', NULL, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(5, '_CONFIGURATION', '<i class="fa fa-cogs fa-fw"></i>', 5, 'true', 'true', NULL, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(11, '_LISTUSER', '', 1, 'true', 'true', 1, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(12, '_MANAGE_GROUPS', '', 2, 'true', 'true', 1, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(13, '_COMPETENCES', '', 3, 'true', 'true', 1, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(14, '_FUNCTIONAL_ROLE', '', 4, 'true', 'true', 1, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(15, '_ADMINISTRATORS', '', 5, 'true', 'true', 1, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(21, '_COURSES', '', 1, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(22, '_LOCATION', '', 2, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(23, '_CONTEST', '', 3, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(24, '_MAN_CERTIFICATE', '', 4, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(25, '_MANAGEMENT_RESERVATION', '', 5, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(26, '_CONTENT_LIBRARY', '', 6, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(27, '_ENROLLRULES', '', 7, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(28, '_TRANSACTION', '', 8, 'true', 'true', 2, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(31, '_WEBPAGES', '', 1, 'true', 'true', 3, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(33, '_NEWS_INTERNAL', '', 3, 'true', 'true', 3, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`,`name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform` ) VALUES(34, '_MANAGEMENT_COMMUNICATION', '', 4, TRUE, TRUE, 3, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(35, '_NEWSLETTER', '', 5, 'true', 'true', 3, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(40, '_REPORT', '', 1, 'true', 'true', 4, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(50, '_FIELD_MANAGER', '', 4, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(51, '_DASHBOARD', '', 1, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(52, '_CONFIG_SYS', '', 2, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(54, '_PLUGIN_MANAGER', '', 4, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(55, '_LANG', '', 5, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(59, '_CONFIG_ELEARNING', '', 3, 'true', 'true', 5, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(151, '_ADMIN_RULES', '', 1, 'true', 'true', 15, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(152, '_ADMIN_MANAGER', '', 2, 'true', 'true', 15, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(211, '_COURSES', '', 1, 'true', 'true', 21, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(212, '_COURSEPATH', '', 2, 'true', 'true', 21, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(213, '_CATALOGUE', '', 3, 'true', 'true', 21, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(241, '_CERTIFICATE', '', 1, 'true', 'true', 24, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(242, '_META_CERTIFICATE', '', 2, 'true', 'true', 24, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(251, '_EVENTS', '', 1, 'true', 'true', 25, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(252, '_CATEGORY', '', 2, 'true', 'true', 25, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(253, '_RESERVATION', '', 3, 'true', 'true', 25, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(501, '_FIELD_MANAGER', '', 1, 'true', 'true', 50, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(502, '_CUSTOMFIELD_MANAGER', '', 2, 'true', 'true', 50, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(521, '_CONFIGURATION', '', 1, 'true', 'true', 52, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(523, '_EVENTMANAGER', '', 3, 'true', 'true', 52, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(524, '_IOTASK', '', 4, 'true', 'true', 52, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(526, '_PRIVACYPOLICIES', '', 6, 'true', 'true', 52, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(528, '_CODE', '', 8, 'true', 'true', 52, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(591, '_MAN_MENU', '', 1, 'true', 'true', 59, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(592, '_MIDDLE_AREA', '', 2, 'true', 'true', 59, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(593, '_QUESTCATEGORY', '', 3, 'true', 'true', 59, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(594, '_TIME_PERIODS', '', 4, 'true', 'true', 59, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(595, '_LABEL', '', 5, 'true', 'true', 59, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(596, '_MYCOURSES', '', 1, 'true', 'true', NULL, NULL, 'lms');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(597, '_CATALOGUE', '', 2, 'false', 'true', NULL, NULL, 'lms');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(598, '_PUBLIC_FORUM', '', 3, 'true', 'true', NULL, NULL, 'lms');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(599, '_HELPDESK', '<span class="glyphicon glyphicon-question-sign top-menu__label"></span>', 1000, 'false', 'true', NULL, NULL, 'lms');
INSERT INTO `core_menu` (`idMenu`,`name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform` ) VALUES(602, '_CATEGORIES', '', '1', TRUE, TRUE, 34, NULL, 'framework');
INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES(603, '_COMMUNICATION_MAN', '', 4, 'true', 'true', 34, NULL, 'framework');
CREATE TABLE IF NOT EXISTS `core_menu_under` (
            `idUnder` int(11) NOT NULL AUTO_INCREMENT,
            `idMenu` int(11) NOT NULL DEFAULT '0',
            `module_name` varchar(255) DEFAULT NULL,
            `default_name` varchar(255) NOT NULL DEFAULT '',
            `default_op` varchar(255) DEFAULT NULL,
            `associated_token` varchar(255) DEFAULT NULL,
            `of_platform` varchar(255) DEFAULT NULL,
            `sequence` int(3) NOT NULL DEFAULT '0',
            `class_file` varchar(255) DEFAULT NULL,
            `class_name` varchar(255) DEFAULT NULL,
            `mvc_path` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`idUnder`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(11, 11, 'usermanagement', '_LISTUSER', '', 'view', 'framework', 1, '', '', 'adm/usermanagement/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(12, 12, 'groupmanagement', '_MANAGE_GROUPS', '', 'view', 'framework', 1, '', '', 'adm/groupmanagement/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(13, 13, 'competences', '_COMPETENCES', '', 'view', 'framework', 1, '', '', 'adm/competences/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(14, 14, 'functionalroles', '_FUNCTIONAL_ROLE', '', 'view', 'framework', 4, '', '', 'adm/functionalroles/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(22, 22, 'location', '_LOCATION', '', 'view', 'alms', 2, '', '', 'alms/location/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(23, 23, 'games', '_CONTEST', '', 'view', 'alms', 3, '', '', 'alms/games/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(26, 26, 'kb', '_CONTENT_LIBRARY', '', 'view', 'alms', 6, '', '', 'alms/kb/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(27, 27, 'enrollrules', '_ENROLLRULES', '', 'view', 'alms', 7, '', '', 'alms/enrollrules/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(28, 28, 'transaction', '_TRANSACTION', '', 'view', 'alms', 8, '', '', 'alms/transaction/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(31, 31, 'webpages', '_WEBPAGES', 'webpages', 'view', 'alms', 1, 'class.webpages.php', 'Module_Webpages', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(32, 32, 'news', '_NEWS', 'news', 'view', 'alms', 2, 'class.news.php', 'Module_News', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(33, 33, 'internal_news', '_NEWS_INTERNAL', 'news', 'view', 'alms', 3, 'class.internal_news.php', 'Module_Internal_News', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(34, 603, 'communication', '_COMMUNICATION_MAN', '', 'view', 'alms', 1, '', '', 'alms/communication/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(35, 35, 'newsletter', '_NEWSLETTER', 'newsletter', 'view', 'framework', 1, 'class.newsletter.php', 'Module_Newsletter', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(40, 40, 'report', '_REPORT', 'reportlist', 'view', 'alms', 1, 'class.report.php', 'Module_Report', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(51, 51, 'dashboard', '_DASHBOARD', '', 'view', 'framework', 1, '', '', 'adm/dashboard/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(54, 54, 'pluginmanager', '_PLUGIN_MANAGER', '', 'view', 'framework', 4, '', '', 'adm/pluginmanager/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(55, 55, 'lang', '_LANG', '', 'view', 'framework', 5, '', '', 'adm/lang/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(151, 151, 'adminrules', '_ADMIN_RULES', '', 'view', 'framework', 1, '', '', 'adm/adminrules/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(152, 152, 'adminmanager', '_ADMIN_MANAGER', '', 'view', 'framework', 1, '', '', 'adm/adminmanager/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(211, 211, 'course', '_COURSES', '', 'view', 'alms', 1, '', '', 'alms/course/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(212, 212, 'coursepath', '_COURSEPATH', 'pathlist', 'view', 'alms', 2, 'class.coursepath.php', 'Module_Coursepath', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(213, 213, 'catalogue', '_CATALOGUE', 'catlist', 'view', 'alms', 3, 'class.catalogue.php', 'Module_Catalogue', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(241, 241, 'certificate', '_CERTIFICATE', 'certificate', 'mod', 'alms', 1, 'class.certificate.php', 'Module_Certificate', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(242, 242, 'aggregated_certificate', '_AGGREGATED_CERTIFICATE', '', 'view', 'alms', 2, '', '', 'alms/aggregatedcertificate/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(251, 251, 'reservation', '_EVENTS', 'view_event', 'view', 'alms', 1, 'class.reservation.php', 'Module_Reservation', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(252, 252, 'reservation', '_CATEGORY', 'view_category', 'view', 'alms', 2, 'class.reservation.php', 'Module_Reservation', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(253, 253, 'reservation', '_RESERVATION', 'view_registration', 'view', 'alms', 3, 'class.reservation.php', 'Module_Reservation', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(501, 501, 'field_manager', '_FIELD_MANAGER', 'field_list', 'view', 'framework', 1, 'class.field_manager.php', 'Module_Field_Manager', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(502, 502, 'customfield_manager', '_CUSTOMFIELD_MANAGER', 'field_list', 'view', 'framework', 2, 'class.customfield_manager.php', 'Module_Customfield_Manager', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(521, 521, 'setting', '_CONFIGURATION', '', 'view', 'framework', 1, 'class.configuration.php', 'Module_Configuration', 'adm/setting/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(523, 523, 'event_manager', '_EVENTMANAGER', 'display', 'view_event_manager', 'framework', 3, 'class.event_manager.php', 'Module_Event_Manager', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(524, 524, 'iotask', '_IOTASK', 'iotask', 'view', 'framework', 4, 'class.iotask.php', 'Module_IOTask', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(526, 526, 'privacypolicy', '_PRIVACYPOLICIES', '', 'view', 'framework', 6, '', '', 'adm/privacypolicy/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(528, 528, 'code', '_CODE', 'list', 'view', 'framework', 8, 'class.code.php', 'Module_Code', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(591, 591, 'amanmenu', '_MAN_MENU', 'mancustom', 'view', 'alms', 1, 'class.amanmenu.php', 'Module_AManmenu', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(592, 592, 'middlearea', '_MIDDLE_AREA', 'view_area', 'view', 'alms', 2, 'class.middlearea.php', 'Module_MiddleArea', '');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(593, 593, 'questcategory', '_QUESTCATEGORY', '', 'view', 'alms', 3, '', '', 'alms/questcategory/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(594, 594, 'timeperiods', '_TIME_PERIODS', '', 'view', 'alms', 4, '', '', 'alms/timeperiods/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(595, 595, 'label', '_LABEL', '', 'view', 'alms', 5, '', '', 'alms/label/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(596, 596, 'course', '_MYCOURSES', NULL, 'view', 'lms', 1, NULL, NULL, 'lms/mycourses/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(597, 597, 'coursecatalogue', '_CATALOGUE', NULL, 'view', 'lms', 2, NULL, NULL, 'lms/catalog/show');
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(598, 598, 'public_forum', '_PUBLIC_FORUM', 'forum', 'view', 'lms', 3, NULL, NULL, NULL);
INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`) VALUES(599, 599, 'helpdesk', '_HELPDESK', 'popup', 'view', 'lms', 1000, NULL, NULL, NULL);
INSERT INTO `core_menu_under` (`idUnder`,`idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path` ) VALUES(602, 602 ,'communication','_CATEGORIES',NULL,'view','framework',1,NULL,NULL,'alms/communication/showCategories');
CREATE TABLE IF NOT EXISTS `core_message` (
            `idMessage` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `sender` int(11) NOT NULL DEFAULT '0',
            `posted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `title` varchar(255) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            `attach` varchar(255) NOT NULL DEFAULT '',
            `priority` int(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idMessage`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_message_user` (
            `idMessage` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `read` tinyint(1) NOT NULL DEFAULT '0',
            `deleted` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idMessage`,`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_newsletter` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_send` int(11) NOT NULL DEFAULT '0',
            `sub` varchar(255) NOT NULL DEFAULT '',
            `msg` text NOT NULL,
            `fromemail` varchar(255) NOT NULL DEFAULT '',
            `language` varchar(255) NOT NULL DEFAULT '',
            `tot` int(11) NOT NULL DEFAULT '0',
            `send_type` enum('email','sms') NOT NULL DEFAULT 'email',
            `stime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `file` text NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_newsletter_sendto` (
            `id_send` int(11) NOT NULL DEFAULT '0',
            `idst` int(11) NOT NULL DEFAULT '0',
            `stime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_send`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_org_chart` (
            `id_dir` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `translation` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_dir`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_org_chart_field` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `id_field` varchar(11) NOT NULL DEFAULT '0',
            `mandatory` enum('true','false') NOT NULL DEFAULT 'false',
            `useraccess` enum('readonly','readwrite','noaccess') NOT NULL DEFAULT 'readonly',
            PRIMARY KEY (`idst`,`id_field`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_org_chart_fieldentry` (
            `id_common` varchar(11) NOT NULL DEFAULT '',
            `id_common_son` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `user_entry` text NOT NULL,
            PRIMARY KEY (`id_common`,`id_common_son`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_org_chart_tree` (
            `idOrg` int(11) NOT NULL AUTO_INCREMENT,
            `idParent` int(11) NOT NULL DEFAULT '0',
            `path` text NOT NULL,
            `lev` int(3) NOT NULL DEFAULT '0',
            `iLeft` int(5) NOT NULL DEFAULT '0',
            `iRight` int(5) NOT NULL DEFAULT '0',
            `code` varchar(255) NOT NULL DEFAULT '',
            `idst_oc` int(11) NOT NULL DEFAULT '0',
            `idst_ocd` int(11) NOT NULL DEFAULT '0',
            `associated_policy` int(11) unsigned DEFAULT NULL,
            `associated_template` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`idOrg`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_password_history` (
            `idst_user` int(11) NOT NULL DEFAULT '0',
            `pwd_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `passw` varchar(100) NOT NULL DEFAULT '',
            `changed_by` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst_user`,`pwd_date`),
            KEY `pwd_date` (`pwd_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_platform` (
            `platform` varchar(255) NOT NULL DEFAULT '',
            `class_file` varchar(255) NOT NULL DEFAULT '',
            `class_name` varchar(255) NOT NULL DEFAULT '',
            `class_file_menu` varchar(255) NOT NULL DEFAULT '',
            `class_name_menu` varchar(255) NOT NULL DEFAULT '',
            `class_name_menu_managment` varchar(255) NOT NULL DEFAULT '',
            `file_class_config` varchar(255) NOT NULL DEFAULT '',
            `class_name_config` varchar(255) NOT NULL DEFAULT '',
            `var_default_template` varchar(255) NOT NULL DEFAULT '',
            `class_default_admin` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `is_active` enum('true','false') NOT NULL DEFAULT 'true',
            `mandatory` enum('true','false') NOT NULL DEFAULT 'true',
            `dependencies` text NOT NULL,
            `main` enum('true','false') NOT NULL DEFAULT 'true',
            `hidden_in_config` enum('true','false') NOT NULL DEFAULT 'false',
            PRIMARY KEY (`platform`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_platform` (`platform`, `class_file`, `class_name`, `class_file_menu`, `class_name_menu`, `class_name_menu_managment`, `file_class_config`, `class_name_config`, `var_default_template`, `class_default_admin`, `sequence`, `is_active`, `mandatory`, `dependencies`, `main`, `hidden_in_config`) VALUES('framework', '', '', 'class.admin_menu_fw.php', 'Admin_Framework', 'Admin_Managment_Framework', 'class.conf_fw.php', 'Config_Framework', 'defaultTemplate', 'Module', 1, 'true', 'true', '', 'false', 'false');
INSERT INTO `core_platform` (`platform`, `class_file`, `class_name`, `class_file_menu`, `class_name_menu`, `class_name_menu_managment`, `file_class_config`, `class_name_config`, `var_default_template`, `class_default_admin`, `sequence`, `is_active`, `mandatory`, `dependencies`, `main`, `hidden_in_config`) VALUES('lms', '', '', 'class.admin_menu_lms.php', 'Admin_Lms', 'Admin_Managment_Lms', 'class.conf_lms.php', 'Config_Lms', 'defaultTemplate', 'LmsAdminModule', 2, 'true', 'false', '', 'true', 'false');
INSERT INTO `core_platform` (`platform`, `class_file`, `class_name`, `class_file_menu`, `class_name_menu`, `class_name_menu_managment`, `file_class_config`, `class_name_config`, `var_default_template`, `class_default_admin`, `sequence`, `is_active`, `mandatory`, `dependencies`, `main`, `hidden_in_config`) VALUES('scs', '', '', 'class.admin_menu_scs.php', 'Admin_Scs', '', 'class.conf_scs.php', 'Config_Scs', 'defaultTemplate', 'ScsAdminModule', 4, 'true', 'false', '', 'false', 'false');
CREATE TABLE IF NOT EXISTS `core_plugin` (
            `plugin_id` int(10) NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL,
            `title` varchar(64) NOT NULL,
            `category` varchar(255) DEFAULT NULL,
            `version` varchar(16) NOT NULL,
            `author` varchar(128) NOT NULL,
            `link` varchar(255) NOT NULL,
            `priority` int(5) NOT NULL,
            `description` text NOT NULL,
            `regroup` int(11) NOT NULL,
            `active` int(1) NOT NULL,
            `core` int(1) NOT NULL,
            PRIMARY KEY (`plugin_id`),
            UNIQUE KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT IGNORE INTO `core_plugin` (`name`, `title`, `category`, `version`, `author`, `link`, `priority`, `description`, `active`, `core`) VALUES ('Tangerine365Auth', 'Forma Auth', '', '1.0', 'Joint Technologies', '', '0', 'forma auth', '1', b'1');
CREATE TABLE IF NOT EXISTS `core_privacypolicy` (
            `id_policy` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `is_default` int(1) NOT NULL DEFAULT '0',
            `lastedit_date` datetime NOT NULL,
            `validity_date` datetime NOT NULL,
            PRIMARY KEY (`id_policy`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_privacypolicy` (`name`, `is_default`, `lastedit_date`, `validity_date`) VALUES( 'Default Privacy Policy', 1, '0000-00-00 00:00:00', '0000-00-00 00:00:00');
CREATE TABLE IF NOT EXISTS `core_privacypolicy_lang` (
            `id_policy` int(11) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `translation` text NOT NULL,
            PRIMARY KEY (`id_policy`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_privacypolicy_user` (
            `id_policy` int(11) NOT NULL,
            `idst` int(11)  NOT NULL,
            `accept_date` datetime NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_pwd_recover` (
            `idst_user` int(11) NOT NULL DEFAULT '0',
            `random_code` varchar(255) NOT NULL DEFAULT '',
            `request_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idst_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_reg_list` (
            `region_id` varchar(100) NOT NULL DEFAULT '',
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `region_desc` varchar(255) NOT NULL DEFAULT '',
            `default_region` tinyint(1) NOT NULL DEFAULT '0',
            `browsercode` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`region_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_reg_list` (`region_id`, `lang_code`, `region_desc`, `default_region`, `browsercode`) VALUES
            ('england', 'english', 'england, usa, ...', 0, 'en-EN, en-US'),
            ('italy', 'italian', 'Italia', 1, 'it');
CREATE TABLE IF NOT EXISTS `core_reg_setting` (
            `region_id` varchar(100) NOT NULL DEFAULT '',
            `val_name` varchar(100) NOT NULL DEFAULT '',
            `value` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`region_id`,`val_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_reg_setting` (`region_id`, `val_name`, `value`) VALUES
            ('england', 'custom_date_format', ''),
            ('england', 'custom_time_format', ''),
            ('england', 'date_format', 'd_m_Y'),
            ('england', 'date_sep', '/'),
            ('england', 'time_format', 'H_i'),
            ('italy', 'custom_date_format', ''),
            ('italy', 'custom_time_format', ''),
            ('italy', 'date_format', 'd_m_Y'),
            ('italy', 'date_sep', '-'),
            ('italy', 'time_format', 'H_i');
CREATE TABLE IF NOT EXISTS `core_requests` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `app` varchar(10) NOT NULL,
            `name` varchar(255) NOT NULL,
            `controller` varchar(255) NOT NULL,
            `model` varchar(255) NOT NULL,
            `plugin` varchar(255) NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_rest_authentication` (
            `id_user` int(11) NOT NULL DEFAULT '0',
            `user_level` int(11) NOT NULL DEFAULT '0',
            `token` varchar(255) NOT NULL DEFAULT '',
            `generation_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `last_enter_date` datetime DEFAULT NULL,
            `expiry_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`token`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_revision` (
            `type` enum('wiki','faq') NOT NULL DEFAULT 'faq',
            `parent_id` int(11) NOT NULL DEFAULT '0',
            `version` int(11) NOT NULL DEFAULT '0',
            `sub_key` varchar(80) NOT NULL DEFAULT '0',
            `author` int(11) NOT NULL DEFAULT '0',
            `rev_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `content` longtext NOT NULL,
            PRIMARY KEY (`type`,`parent_id`,`version`,`sub_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_role` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `roleid` varchar(255) NOT NULL DEFAULT '',
            `description` varchar(255) DEFAULT NULL,
            `idPlugin` INT(10) NULL,
            PRIMARY KEY (`idst`),
            KEY `roleid` (`roleid`)
            -- CONSTRAINT FOREIGN KEY (`idPlugin`) REFERENCES `core_plugin`(`plugin_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 PACK_KEYS=0;
INSERT INTO `core_role` (`idst`, `roleid`, `description`) VALUES
            (7, '/framework/admin/adminmanager/mod', NULL),
            (8, '/framework/admin/adminmanager/view', NULL),
            (9, '/framework/admin/adminrules/view', NULL),
            (10, '/framework/admin/dashboard/view', NULL),
            (11, '/framework/admin/dashboard/view', NULL),
            (12, '/framework/admin/directory/approve_waiting_user', NULL),
            (13, '/framework/admin/event_manager/view_event_manager', NULL),
            (14, '/framework/admin/field_manager/add', NULL),
            (15, '/framework/admin/field_manager/del', NULL),
            (16, '/framework/admin/field_manager/mod', NULL),
            (17, '/framework/admin/field_manager/view', NULL),
            (18, '/framework/admin/groupmanagement/add', NULL),
            (19, '/framework/admin/groupmanagement/associate_user', NULL),
            (20, '/framework/admin/groupmanagement/del', NULL),
            (21, '/framework/admin/groupmanagement/mod', NULL),
            (22, '/framework/admin/groupmanagement/view', NULL),
            (23, '/framework/admin/iotask/view', NULL),
            (24, '/framework/admin/kb/mod', NULL),
            (25, '/framework/admin/kb/view', NULL),
            (26, '/framework/admin/lang/mod', NULL),
            (27, '/framework/admin/lang/view', NULL),
            (28, '/framework/admin/newsletter/view', NULL),
            (31, '/framework/admin/usermanagement/add', NULL),
            (32, '/framework/admin/usermanagement/approve_waiting_user', NULL),
            (33, '/framework/admin/usermanagement/del', NULL),
            (34, '/framework/admin/usermanagement/mod', NULL),
            (35, '/framework/admin/usermanagement/view', NULL),
            (36, '/lms/admin/amanmenu/mod', NULL),
            (37, '/lms/admin/amanmenu/view', NULL),
            (38, '/lms/admin/catalogue/mod', NULL),
            (39, '/lms/admin/catalogue/view', NULL),
            (40, '/lms/admin/certificate/mod', NULL),
            (41, '/lms/admin/certificate/view', NULL),
            (42, '/lms/admin/classroom/view', NULL),
            (43, '/lms/admin/communication/mod', NULL),
            (44, '/lms/admin/communication/view', NULL),
            (45, '/lms/admin/course/add', NULL),
            (46, '/lms/admin/course/del', NULL),
            (47, '/lms/admin/course/mod', NULL),
            (48, '/lms/admin/course/moderate', NULL),
            (49, '/lms/admin/course/subscribe', NULL),
            (50, '/lms/admin/course/view', NULL),
            (51, '/lms/admin/coursepath/mod', NULL),
            (52, '/lms/admin/coursepath/moderate', NULL),
            (53, '/lms/admin/coursepath/subscribe', NULL),
            (54, '/lms/admin/coursepath/view', NULL),
            (55, '/lms/admin/enrollrules/view', NULL),
            (56, '/lms/admin/games/mod', NULL),
            (57, '/lms/admin/games/subscribe', NULL),
            (58, '/lms/admin/games/view', NULL),
            (59, '/lms/admin/internal_news/mod', NULL),
            (60, '/lms/admin/internal_news/view', NULL),
            (61, '/lms/admin/kb/view', NULL),
            (62, '/lms/admin/label/view', NULL),
            (63, '/lms/admin/middlearea/view', NULL),
            (64, '/lms/admin/news/mod', NULL),
            (65, '/lms/admin/news/view', NULL),
            (66, '/lms/admin/preassessment/mod', NULL),
            (67, '/lms/admin/preassessment/subscribe', NULL),
            (68, '/lms/admin/preassessment/view', NULL),
            (69, '/lms/admin/questcategory/mod', NULL),
            (70, '/lms/admin/questcategory/view', NULL),
            (71, '/lms/admin/report/mod', NULL),
            (72, '/lms/admin/report/view', NULL),
            (73, '/lms/admin/reservation/mod', NULL),
            (74, '/lms/admin/reservation/view', NULL),
            (75, '/lms/admin/timeperiods/mod', NULL),
            (76, '/lms/admin/timeperiods/view', NULL),
            (77, '/lms/admin/transaction/view', NULL),
            (78, '/lms/admin/webpages/mod', NULL),
            (79, '/lms/admin/webpages/view', NULL),
            (80, '/lms/course/public/course/view', NULL),
            (81, '/lms/course/public/course_autoregistration/view', NULL),
            (82, '/lms/course/public/coursecatalogue/view', NULL),
            (83, '/lms/course/public/message/send_all', NULL),
            (84, '/lms/course/public/message/view', NULL),
            (85, '/lms/course/public/mycertificate/view', NULL),
            (86, '/lms/course/public/mycompetences/view', NULL),
            (87, '/lms/course/public/mygroup/view', NULL),
            (88, '/lms/course/public/profile/mod', NULL),
            (89, '/lms/course/public/profile/view', NULL),
            (90, '/lms/course/public/tprofile/view', NULL),
            (91, '/lms/course/public/public_forum/view', NULL),
            (92, '/lms/course/public/public_forum/add', NULL),
            (93, '/lms/course/public/public_forum/del', NULL),
            (94, '/lms/course/public/public_forum/mod', NULL),
            (95, '/lms/course/public/public_forum/moderate', NULL),
            (96, '/lms/course/public/public_forum/upload', NULL),
            (97, '/lms/course/public/public_forum/write', NULL),
            (111, '/framework/admin/functionalroles/view', NULL),
            (112, '/framework/admin/functionalroles/mod', NULL),
            (113, '/framework/admin/functionalroles/associate_user', NULL),
            (114, '/framework/admin/competences/view', NULL),
            (115, '/framework/admin/competences/mod', NULL),
            (116, '/framework/admin/competences/associate_user', NULL),
            (118, '/framework/admin/code/view', NULL),
            (119, '/framework/admin/setting/view', NULL),
            (120, '/lms/admin/meta_certificate/view', NULL),
            (121, '/lms/admin/meta_certificate/mod', NULL),
            (122, '/framework/admin/usermanagement/mod_org', NULL),
            (175, '/lms/course/private/advice/mod', NULL),
            (176, '/lms/course/private/advice/view', NULL),
            (177, '/lms/course/private/calendar/mod', NULL),
            (178, '/lms/course/private/calendar/personal', NULL),
            (179, '/lms/course/private/calendar/view', NULL),
            (181, '/lms/course/private/conference/mod', NULL),
            (182, '/lms/course/private/conference/view', NULL),
            (183, '/lms/course/private/course/mod', NULL),
            (184, '/lms/course/private/course/view', NULL),
            (185, '/lms/course/private/course/view_info', NULL),
            (186, '/lms/course/private/coursereport/mod', NULL),
            (187, '/lms/course/private/coursereport/view', NULL),
            (188, '/lms/course/private/forum/add', NULL),
            (189, '/lms/course/private/forum/del', NULL),
            (190, '/lms/course/private/forum/mod', NULL),
            (191, '/lms/course/private/forum/moderate', NULL),
            (192, '/lms/course/private/forum/upload', NULL),
            (193, '/lms/course/private/forum/view', NULL),
            (194, '/lms/course/private/forum/write', NULL),
            (195, '/lms/course/private/gradebook/view', NULL),
            (196, '/lms/course/private/groups/mod', NULL),
            (197, '/lms/course/private/groups/subscribe', NULL),
            (198, '/lms/course/private/groups/view', NULL),
            (199, '/lms/course/private/htmlfront/mod', NULL),
            (200, '/lms/course/private/htmlfront/view', NULL),
            (201, '/lms/course/private/light_repo/mod', NULL),
            (202, '/lms/course/private/light_repo/view', NULL),
            (203, '/lms/course/private/manmenu/mod', NULL),
            (204, '/lms/course/private/manmenu/view', NULL),
            (205, '/lms/course/private/newsletter/view', NULL),
            (206, '/lms/course/private/notes/view', NULL),
            (207, '/lms/course/private/organization/view', NULL),
            (208, '/lms/course/private/project/add', NULL),
            (209, '/lms/course/private/project/del', NULL),
            (210, '/lms/course/private/project/mod', NULL),
            (211, '/lms/course/private/project/view', NULL),
            (212, '/lms/course/private/quest_bank/mod', NULL),
            (213, '/lms/course/private/quest_bank/view', NULL),
            (214, '/lms/course/private/reservation/mod', NULL),
            (215, '/lms/course/private/reservation/view', NULL),
            (216, '/lms/course/private/statistic/view', NULL),
            (217, '/lms/course/private/stats/view_course', NULL),
            (218, '/lms/course/private/stats/view_user', NULL),
            (219, '/lms/course/private/storage/home', NULL),
            (220, '/lms/course/private/storage/lesson', NULL),
            (221, '/lms/course/private/storage/public', NULL),
            (222, '/lms/course/private/storage/view', NULL),
            (223, '/lms/course/private/wiki/admin', NULL),
            (224, '/lms/course/private/wiki/edit', NULL),
            (225, '/lms/course/private/wiki/view', NULL),
            (226, '/lms/admin/location/view', NULL),
            (227, '/lms/admin/location/mod', NULL),
            (228, '/lms/admin/coursecategory/add', NULL),
            (229, '/lms/admin/coursecategory/mod', NULL),
            (230, '/lms/admin/coursecategory/del', NULL),
            (231, '/framework/admin/usermanagement/add_org', NULL),
            (232, '/framework/admin/usermanagement/mod_org', NULL),
            (233, '/framework/admin/usermanagement/del_org', NULL),
            (234, '/lms/course/private/light_repo/view_all', NULL),
            (235, '/framework/admin/customfield_manager/view', NULL),
            (236, '/framework/admin/customfield_manager/add', NULL),
            (237, '/framework/admin/customfield_manager/mod', NULL),
            (238, '/framework/admin/customfield_manager/del', NULL),
            (280, '/framework/admin/pluginmanager/view', NULL),
            (295,'/lms/course/private/statistic/view_all', NULL),
            (296,'/lms/course/private/stats/view_all_statuser', NULL),
            (297,'/lms/course/private/stats/view_all_statcourse', NULL),
            (298,'/lms/course/private/coursestats/view_all', NULL),
            (299,'/lms/course/private/coursereport/view_all', NULL),
            (300, '/lms/course/public/helpdesk/view', NULL),
            (11553, '/framework/admin/usermanagement/associate_user', NULL),
            (11757, '/lms/course/private/coursestats/view', ''),
            (11835, '/lms/course/private/presence/view', ''),
            (11836, '/lms/admin/certificate/assign', NULL),
            (11837, '/lms/admin/certificate/release', NULL),
            (11838, '/lms/admin/report/schedule', NULL),
            (11839, '/lms/course/public/dashboard/view', NULL);
CREATE TABLE IF NOT EXISTS `core_role_members` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `idstMember` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst`,`idstMember`)
            -- CONSTRAINT FOREIGN KEY (idst) REFERENCES core_role(idst) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_role_members` (`idst`, `idstMember`) VALUES
            (7,3),
            (8,3),
            (9,3),
            (10,3),
            (11,3),
            (12,3),
            (13,3),
            (14,3),
            (15,3),
            (16,3),
            (17,3),
            (18,3),
            (19,3),
            (20,3),
            (21,3),
            (22,3),
            (23,3),
            (24,3),
            (25,3),
            (26,3),
            (27,3),
            (28,3),
            (31,3),
            (32,3),
            (33,3),
            (34,3),
            (35,3),
            (36,3),
            (37,3),
            (38,3),
            (39,3),
            (40,3),
            (41,3),
            (42,3),
            (43,3),
            (44,3),
            (45,3),
            (46,3),
            (47,3),
            (48,3),
            (49,3),
            (50,3),
            (51,3),
            (52,3),
            (53,3),
            (54,3),
            (55,3),
            (56,3),
            (57,3),
            (58,3),
            (59,3),
            (60,3),
            (61,3),
            (62,3),
            (63,3),
            (64,3),
            (65,3),
            (66,3),
            (67,3),
            (68,3),
            (69,3),
            (70,3),
            (71,3),
            (72,3),
            (73,3),
            (74,3),
            (75,3),
            (76,3),
            (77,3),
            (78,3),
            (79,3),
            (80,1),
            (81,1),
            (82,1),
            (83,1),
            (84,1),
            (85,1),
            (86,1),
            (87,1),
            (88,1),
            (89,1),
            (90,1),
            (91,1),
            (92,3),
            (93,3),
            (94,3),
            (95,3),
            (96,1),
            (96,3),
            (97,1),
            (97,3),
            (111,3),
            (112,3),
            (113,3),
            (114,3),
            (115,3),
            (116,3),
            (118,3),
            (119,3),
            (120,3),
            (121,3),
            (122,3),
            (186,10893),
            (186,10894),
            (186,10895),
            (187,10893),
            (187,10894),
            (187,10895),
            (187,10896),
            (187,10897),
            (187,10898),
            (187,10899),
            (195,10893),
            (195,10894),
            (195,10895),
            (195,10896),
            (195,10897),
            (195,10898),
            (195,10899),
            (207,10893),
            (207,10894),
            (207,10895),
            (207,10896),
            (207,10897),
            (207,10898),
            (216,10893),
            (216,10894),
            (216,10895),
            (216,10896),
            (217,10893),
            (217,10894),
            (217,10895),
            (217,10896),
            (218,10893),
            (218,10894),
            (218,10895),
            (218,10896),
            (219,10893),
            (219,10894),
            (220,10893),
            (220,10894),
            (220,10895),
            (221,10893),
            (221,10894),
            (222,10893),
            (222,10894),
            (222,10895),
            (226,3),
            (227,3),
            (228,3),
            (229,3),
            (230,3),
            (235,3),
            (236,3),
            (237,3),
            (238,3),
            (280,3),
            (11553,3),
            (11757,10893),
            (11757,10894),
            (11757,10895),
            (11757,10896),
            (175, 301),
            (175, 302),
            (175, 303),
            (175, 304),
            (176, 301),
            (176, 302),
            (176, 303),
            (176, 304),
            (176, 305),
            (176, 306),
            (176, 307),
            (177, 301),
            (177, 302),
            (177, 303),
            (177, 304),
            (178, 301),
            (178, 302),
            (178, 303),
            (178, 304),
            (179, 301),
            (179, 302),
            (179, 303),
            (179, 304),
            (179, 305),
            (179, 306),
            (179, 307),
            (181, 301),
            (181, 302),
            (181, 303),
            (181, 304),
            (182, 301),
            (182, 302),
            (182, 303),
            (182, 304),
            (182, 305),
            (182, 306),
            (182, 307),
            (183, 301),
            (183, 302),
            (183, 303),
            (183, 304),
            (185, 301),
            (185, 302),
            (185, 303),
            (185, 304),
            (185, 305),
            (185, 306),
            (185, 307),
            (186, 301),
            (186, 302),
            (186, 303),
            (186, 304),
            (187, 301),
            (187, 302),
            (187, 303),
            (187, 304),
            (188, 301),
            (188, 302),
            (188, 303),
            (188, 304),
            (189, 301),
            (189, 302),
            (189, 303),
            (189, 304),
            (190, 301),
            (190, 302),
            (190, 303),
            (190, 304),
            (191, 301),
            (191, 302),
            (191, 303),
            (191, 304),
            (192, 301),
            (192, 302),
            (192, 303),
            (192, 304),
            (192, 305),
            (193, 301),
            (193, 302),
            (193, 303),
            (193, 304),
            (193, 305),
            (193, 306),
            (193, 307),
            (194, 301),
            (194, 302),
            (194, 303),
            (194, 304),
            (194, 305),
            (195, 301),
            (195, 302),
            (195, 303),
            (195, 304),
            (195, 305),
            (195, 306),
            (195, 307),
            (196, 301),
            (196, 302),
            (196, 303),
            (196, 304),
            (197, 301),
            (197, 302),
            (197, 303),
            (197, 304),
            (198, 301),
            (198, 302),
            (198, 303),
            (198, 304),
            (199, 301),
            (199, 302),
            (199, 303),
            (200, 301),
            (200, 302),
            (200, 303),
            (200, 304),
            (200, 305),
            (200, 306),
            (200, 307),
            (201, 301),
            (201, 302),
            (201, 303),
            (201, 304),
            (202, 301),
            (202, 302),
            (202, 303),
            (202, 304),
            (202, 305),
            (203, 301),
            (204, 301),
            (205, 301),
            (205, 302),
            (205, 303),
            (205, 304),
            (207, 301),
            (207, 302),
            (207, 303),
            (207, 304),
            (207, 305),
            (207, 306),
            (207, 307),
            (216, 301),
            (216, 302),
            (216, 303),
            (216, 304),
            (217, 301),
            (217, 302),
            (217, 303),
            (217, 304),
            (218, 301),
            (218, 302),
            (218, 303),
            (218, 304),
            (219, 301),
            (219, 302),
            (220, 301),
            (220, 302),
            (220, 303),
            (220, 304),
            (221, 301),
            (221, 302),
            (222, 301),
            (222, 302),
            (222, 303),
            (222, 304),
            (296, 301),
            (297, 301),
            (297, 302),
            (297, 303),
            (297, 304),
            (11757, 301),
            (11757, 302),
            (11757, 303),
            (11757, 304),
            (11835, 301),
            (11835, 302),
            (11835, 303),
            (11835, 304);
CREATE TABLE IF NOT EXISTS `core_rules` (
            `id_rule` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `rule_type` varchar(10) NOT NULL DEFAULT '',
            `creation_date` date NOT NULL DEFAULT '0000-00-00',
            `rule_active` tinyint(1) NOT NULL DEFAULT '0',
            `course_list` text NOT NULL,
            PRIMARY KEY (`id_rule`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `core_rules` (`id_rule`, `title`, `lang_code`, `rule_type`, `creation_date`, `rule_active`, `course_list`) VALUES
        (0, '', 'all', 'base', '0000-00-00', 1, '');
CREATE TABLE IF NOT EXISTS `core_rules_entity` (
            `id_rule` int(11) NOT NULL DEFAULT '0',
            `id_entity` varchar(50) NOT NULL DEFAULT '',
            `course_list` text NOT NULL,
            PRIMARY KEY (`id_rule`,`id_entity`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_rules_log` (
            `id_log` int(11) NOT NULL AUTO_INCREMENT,
            `log_action` varchar(255) NOT NULL DEFAULT '',
            `log_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `applied` text NOT NULL,
            PRIMARY KEY (`id_log`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_setting` (
            `param_name` varchar(255) NOT NULL DEFAULT '',
            `param_value` text NOT NULL,
            `value_type` varchar(25) NOT NULL DEFAULT 'string',
            `max_size` int(3) NOT NULL DEFAULT '255',
            `pack` varchar(25) NOT NULL DEFAULT 'main',
            `regroup` int(11) NOT NULL DEFAULT '0',
            `sequence` int(5) NOT NULL DEFAULT '0',
            `param_load` tinyint(1) NOT NULL DEFAULT '1',
            `hide_in_modify` tinyint(1) NOT NULL DEFAULT '0',
            `extra_info` text NOT NULL,
            PRIMARY KEY (`param_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_setting` (`param_name`, `param_value`, `value_type`, `max_size`, `pack`, `regroup`, `sequence`, `param_load`, `hide_in_modify`, `extra_info`) VALUES
            ('accessibility', 'off', 'enum', 255, '0', 8, 5, 1, 0, ''),
            ('Clear_Twig_Cache', 'index.php?r=adm/setting/clearTwigCache', 'button', 2, 'twig_cache', 8, 27, 0, 0, ''),
            ('common_admin_session', 'on', 'enum', 3, 'security', 8, 24, 1, 0, ''),
            ('conference_creation_limit_per_user', '99999999999', 'string', 255, '0', 6, 0, 1, 0, ''),
            ('course_block', 'off', 'enum', 3, '0', 4, 15, 1, 0, ''),
            ('ignore_score', 'off', 'enum', 3, '0', 4, 16, 1, 0, ''),
            ('course_quota', '500', 'string', 255, '0', 4, 9, 1, 0, ''),
            ('currency_symbol', '€', 'string', 10, 'ecommerce', 4, 18, 1, 0, ''),
            ('ldap_user_string', 'user@domain2.domain1', 'string', 255, 'email_settings', 9, 4, 1, 0, ''),
            ('custom_fields_mandatory_for_admin', 'off', 'enum', 3, 'register', 3, 21, 1, 0, ''),
            ('defaultTemplate', 'standard', 'template', 255, '0', 1, 4, 1, 0, ''),
            ('default_language', 'italian', 'language', 255, '0', 1, 3, 1, 0, ''),
            ('do_debug', 'off', 'enum', 3, 'debug', 8, 8, 1, 0, ''),
            ('file_upload_whitelist', 'rar,exe,zip,jpg,gif,png,txt,csv,rtf,xml,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,pdf,xps,mp4,mp3,flv,swf,mov,wav,ogg,flac,wma,wmv,jpeg,m4v,mkv', 'string', 65535, 'security', 8, 27, 1, 0, ''),
            ('google_stat_code', '', 'textarea', 65535, 'google', 8, 28, 1, 0, ''),
            ('google_stat_in_lms', '0', 'check', 1, 'google', 8, 29, 1, 0, ''),
            ('hide_empty_category', 'on', 'enum', 3, '0', 4, 6, 1, 0, ''),
            ('home_page_option', 'my_courses', 'home_page_option', 255, '0', 4, 1, 1, 0, ''),
            ('hour_request_limit', '48', 'int', 2, 'register', 3, 13, 0, 0, ''),
            ('hteditor', 'tinymce', 'hteditor', 255, '0', 1, 6, 1, 0, ''),
            ('htmledit_image_admin', '1', 'check', 255, '0', 8, 1, 1, 0, ''),
            ('htmledit_image_godadmin', '1', 'check', 255, '0', 8, 0, 1, 0, ''),
            ('htmledit_image_user', '1', 'check', 255, '0', 8, 2, 1, 0, ''),
            ('kb_filter_by_user_access', 'on', 'enum', 3, '0', 4, 14, 1, 0, ''),
            ('kb_show_uncategorized', 'on', 'enum', 3, '0', 4, 13, 1, 0, ''),
            ('lang_check', 'off', 'enum', 3, 'debug', 8, 7, 1, 0, ''),
            ('lastfirst_mandatory', 'off', 'enum', 3, 'register', 3, 14, 2, 0, ''),
            ('ldap_port', '389', 'string', 5, '0', 9, 1, 1, 0, ''),
            ('ldap_server', '192.168.0.1', 'string', 255, '0', 9, 3, 1, 0, ''),
            ('ldap_used', 'off', 'enum', 3, '0', 9, 2, 1, 0, ''),
            ('maintenance', 'off', 'enum', 3, 'security', 8, 25, 0, 0, ''),
            ('maintenance_pw', 'manutenzione', 'string', 16, 'security', 8, 26, 0, 0, ''),
            ('mandatory_code', 'off', 'enum', 3, 'register', 3, 18, 1, 0, ''),
            ('max_log_attempt', '0', 'int', 3, '0', 3, 4, 0, 0, ''),
            ('nl_sendpause', '20', 'int', 3, 'newsletter', 8, 10, 1, 0, ''),
            ('nl_sendpercycle', '200', 'int', 4, 'newsletter', 8, 9, 1, 0, ''),
            ('no_answer_in_poll', 'off', 'enum', 3, '0', 4, 11, 1, 0, ''),
            ('no_answer_in_test', 'off', 'enum', 3, '0', 4, 10, 1, 0, ''),
            ('on_catalogue_empty', 'on', 'enum', 3, '0', 4, 5, 1, 0, ''),
            ('on_path_in_mycourses', 'off', 'enum', 3, '0', 4, 3, 1, 0, ''),
            ('on_usercourse_empty', 'off', 'on_usercourse_empty', 3, '0', 4, 2, 1, 0, ''),
            ('orgchart_singlenode', 'off', 'enum', 3, 'register', 3, 21, 1, 0, ''),
            ('owned_by', 'Copyright (c) forma.lms', 'html', 255, '0', 1, 7, 1, 0, ''),
            ('page_title', 'Forma E-learning', 'string', 255, '0', 1, 1, 1, 0, ''),
            ('pass_alfanumeric', 'off', 'enum', 3, 'password', 3, 6, 1, 0, ''),
            ('pass_algorithm', '1', 'password_algorithms', 255, 'password', 3, 6, 1, 0, ''),
            ('pass_change_first_login', 'on', 'enum', 3, 'password', 3, 8, 1, 0, ''),
            ('pass_max_time_valid', '0', 'int', 4, 'password', 3, 9, 1, 0, ''),
            ('pass_min_char', '8', 'int', 2, 'password', 3, 7, 0, 0, ''),
            ('pathcourse', 'course/', 'string', 255, 'path', 8, 11, 1, 0, ''),
            ('pathfield', 'field/', 'string', 255, 'path', 8, 12, 1, 0, ''),
            ('pathforum', 'forum/', 'string', 255, 'path', 8, 14, 1, 0, ''),
            ('pathlesson', 'item/', 'string', 255, 'path', 8, 15, 1, 0, ''),
            ('pathmessage', 'message/', 'string', 255, 'path', 8, 16, 1, 0, ''),
            ('pathphoto', 'photo/', 'string', 255, 'path', 8, 13, 1, 0, ''),
            ('pathprj', 'project/', 'string', 255, 'path', 8, 20, 1, 1, ''),
            ('pathscorm', 'scorm/', 'string', 255, 'path', 8, 17, 1, 0, ''),
            ('pathsponsor', 'sponsor/', 'string', 255, 'path', 8, 18, 1, 0, ''),
            ('pathtest', 'test/', 'string', 255, 'path', 8, 19, 1, 0, ''),
            ('paypal_currency', 'EUR', 'string', 255, 'ecommerce', 4, 17, 1, 0, ''),
            ('paypal_mail', '', 'string', 255, 'ecommerce', 4, 16, 1, 0, ''),
            ('paypal_sandbox', 'on', 'enum', 3, 'ecommerce', 4, 19, 1, 0, ''),
            ('privacy_policy', 'on', 'enum', 3, 'register', 3, 15, 0, 0, ''),
            ('profile_modify', 'allow', 'profile_modify', 16, '0', 3, 1, 1, 0, ''),
            ('profile_modify_url', '', 'string', 255, '0', 3, 2, 1, 0, ''),
            ('register_deleted_user', 'off', 'enum', 3, '0', 3, 3, 1, 0, ''),
            ('register_type', 'admin', 'register_type', 10, 'register', 3, 11, 0, 0, ''),
            ('registration_code_type', '0', 'registration_code_type', 3, 'register', 3, 17, 1, 0, ''),
            ('request_mandatory_fields_compilation', 'on', 'enum', 3, '0', 3, 2, 1, 0, ''),
            ('rest_auth_api_key', '', 'string', 255, 'api', 9, 11, 1, 0, ''),
            ('rest_auth_api_secret', '', 'string', 255, 'api', 9, 13, 1, 0, ''),
            ('rest_auth_code', '', 'string', 255, 'api', 9, 8, 1, 0, ''),
            ('rest_auth_lifetime', '60', 'int', 3, 'api', 9, 12, 1, 0, ''),
            ('rest_auth_method', '1', 'rest_auth_sel_method', 3, 'api', 9, 9, 1, 0, ''),
            ('rest_auth_update', 'off', 'enum', 3, 'api', 9, 10, 1, 0, ''),
            ('save_log_attempt', 'no', 'save_log_attempt', 255, '0', 3, 5, 0, 0, ''),
            ('sco_direct_play', 'on', 'enum', 3, '0', 8, 3, 1, 0, ''),
            ('sender_event', 'sample@localhost.localdomain', 'string', 255, 'email_settings', 1, 1, 1, 0, ''),
            ('use_sender_aclname', '', 'string', 255, 'email_settings', 1, 2, 1, 0, ''),
            ('mail_sender', 'sample@localhost.localdomain', 'string', 255, 'email_settings', 1, 3, 0, 0, ''),
            ('mail_sender_name_from', '', 'string', 255, 'email_settings', 1, 4, 0, 0, ''),
            ('customer_help_email', '', 'string', 255, 'helpdesk', 1, 1, 1, 0, ''),
            ('customer_help_name_from', '', 'string', 255, 'helpdesk', 1, 2, 1, 0, ''),
            ('customer_help_subj_pfx', '', 'string', 255, 'helpdesk', 1, 3, 1, 0, ''),
            ('send_cc_for_system_emails', '', 'string', 255, 'email_settings_cc', 1, 1, 1, 0, ''),
            ('send_ccn_for_system_emails', '', 'string', 255, 'email_settings_cc', 1, 2, 1, 0, ''),
            ('session_ip_control', 'off', 'enum', 3, 'security', 8, 22, 1, 0, ''),
            ('sms_cell_num_field', '1', 'field_select', 5, '0', 11, 6, 1, 0, ''),
            ('sms_credit', '0', 'string', 20, '0', 1, 0, 1, 1, ''),
            ('sms_gateway', 'smsmarket', 'string', 50, '0', 11, 0, 1, 1, ''),
            ('sms_gateway_host', '193.254.241.47', 'string', 15, '0', 11, 8, 1, 0, ''),
            ('sms_gateway_id', '3', 'sel_sms_gateway', 1, '0', 11, 7, 1, 0, ''),
            ('sms_gateway_pass', '', 'string', 255, '0', 11, 5, 1, 0, ''),
            ('sms_gateway_port', '26', 'int', 5, '0', 11, 9, 1, 0, ''),
            ('sms_gateway_user', '', 'string', 50, '0', 11, 4, 1, 0, ''),
            ('sms_international_prefix', '+39', 'string', 3, '0', 11, 1, 1, 0, ''),
            ('sms_sent_from', '0', 'string', 25, '0', 11, 2, 1, 0, ''),
            ('sso_secret', '', 'text', 255, '0', 9, 6, 1, 0, ''),
            ('sso_token', 'off', 'enum', 3, '0', 9, 5, 1, 0, ''),
            ('stop_concurrent_user', 'on', 'enum', 3, 'security', 8, 23, 1, 0, ''),
            ('tablist_mycourses', 'name,code,status', 'tablist_mycourses', 255, '0', 4, 4, 1, 0, ''),
            ('template_domain', '', 'template_domain_node', 65535, '0', 8, 9, 1, 0, ''),
            ('templ_use_field', '0', 'id_field', 11, '0', 1, 0, 1, 1, ''),
            ('title_organigram_chart', 'Forma', 'string', 255, '0', 1, 0, 1, 1, ''),
            ('tracking', 'off', 'enum', 3, '0', 4, 12, 1, 0, ''),
            ('ttlSession', '4000', 'int', 5, '0', 8, 6, 1, 0, ''),
            ('url', 'http://localhost/forma-dev/html/', 'string', 255, '0', 1, 2, 1, 0, ''),
            ('user_pwd_history_length', '3', 'int', 3, 'password', 3, 10, 1, 0, ''),
            ('user_quota', '50', 'string', 255, '0', 8, 6, 1, 0, ''),
            ('use_advanced_form', 'off', 'enum', 3, 'register', 3, 16, 1, 0, ''),
            ('use_course_label', 'off', 'enum', 3, '0', 4, 7, 1, 0, ''),
            ('use_rest_api', 'off', 'enum', 3, 'api', 9, 7, 1, 0, ''),
            ('use_tag', 'on', 'enum', 3, '0', 4, 8, 1, 0, ''),
            ('visuItem', '25', 'int', 3, '0', 2, 1, 1, 1, ''),
            ('visuNewsHomePage', '3', 'int', 5, '0', 1, 0, 1, 1, ''),
            ('welcome_use_feed', 'on', 'enum', 3, '0', 1, 0, 1, 1, ''),
            ('purchase_user', '', 'string', 255, 'ecommerce', 4, 18, 1, 0, '');
CREATE TABLE IF NOT EXISTS `core_setting_group` (
            `path_name` varchar(255) NOT NULL DEFAULT '',
            `idst` int(11) NOT NULL DEFAULT '0',
            `value` text NOT NULL,
            PRIMARY KEY (`path_name`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_setting_list` (
            `path_name` varchar(255) NOT NULL DEFAULT '',
            `label` varchar(255) NOT NULL DEFAULT '',
            `default_value` text NOT NULL,
            `type` varchar(255) NOT NULL DEFAULT '',
            `visible` tinyint(1) NOT NULL DEFAULT '0',
            `load_at_startup` tinyint(1) NOT NULL DEFAULT '0',
            `sequence` int(3) NOT NULL DEFAULT '0',
            PRIMARY KEY (`path_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_setting_list` (`path_name`, `label`, `default_value`, `type`, `visible`, `load_at_startup`, `sequence`) VALUES
            ('admin_rules.course_presence_admin', '_COURSE_PRESENCE_ADMIN', 'off', 'enum', 1, 1, 7),
            ('admin_rules.direct_course_subscribe', '_DIRECT_COURSE_SUBSCRIBE', 'off', 'enum', 1, 1, 6),
            ('admin_rules.direct_user_insert', '_DIRECT_USER_INSERT', 'off', 'enum', 1, 1, 3),
            ('admin_rules.limit_course_subscribe', '_LIMIT_COURSE_SUBSCRIBE', 'off', 'enum', 1, 1, 4),
            ('admin_rules.limit_user_insert', '_LIMIT_USER_INSERT', 'off', 'enum', 1, 1, 1),
            ('admin_rules.max_course_subscribe', '_MAX_COURSE_SUBSCRIBE', '0', 'integer', 1, 1, 5),
            ('admin_rules.max_user_insert', '_MAX_USER_INSERT', '0', 'integer', 1, 1, 2),
            ('admin_rules.user_lang_assigned', '', '', 'string', 0, 1, 0),
            ('ui.directory.custom_columns', '_CUSTOM_COLUMS', '', 'hidden', 0, 1, 0),
            ('ui.language', '_LANGUAGE', '', 'language', 1, 1, 0),
            ('user_rules.field_policy', '', '', 'serialized', 0, 1, 0),
            ('user_rules.user_quota', '', '-1', 'int', 0, 1, 0),
            ('user_rules.user_quota_used', '', '0', 'int', 0, 1, 0);
CREATE TABLE IF NOT EXISTS `core_setting_user` (
            `path_name` varchar(255) NOT NULL DEFAULT '',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `value` text NOT NULL,
            PRIMARY KEY (`path_name`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_st` (
            `idst` int(11) unsigned NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (`idst`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 COMMENT='Security Tokens';
INSERT INTO `core_st` (`idst`) VALUES
            (11831),
            (11832),
            (11833),
            (11834),
            (11835),
            (11836),
            (11837),
            (11838),
            (11839);
CREATE TABLE IF NOT EXISTS `core_tag` (
            `id_tag` int(11) NOT NULL AUTO_INCREMENT,
            `tag_name` varchar(255) NOT NULL DEFAULT '',
            `id_parent` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_tag`),
            KEY `tag_name` (`tag_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_tag_relation` (
            `id_tag` int(11) NOT NULL DEFAULT '0',
            `id_resource` int(11) NOT NULL DEFAULT '0',
            `resource_type` varchar(255) NOT NULL DEFAULT '',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `private` tinyint(1) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_tag`,`id_resource`,`resource_type`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_tag_resource` (
            `id_resource` int(11) NOT NULL DEFAULT '0',
            `resource_type` varchar(255) NOT NULL DEFAULT '',
            `title` varchar(255) NOT NULL DEFAULT '',
            `sample_text` text NOT NULL,
            `permalink` text NOT NULL,
            PRIMARY KEY (`id_resource`,`resource_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_task` (
            `name` varchar(50) NOT NULL DEFAULT '',
            `description` varchar(255) NOT NULL DEFAULT '',
            `conn_source` varchar(50) NOT NULL DEFAULT '',
            `conn_destination` varchar(50) NOT NULL DEFAULT '',
            `schedule_type` enum('at','any') NOT NULL DEFAULT 'at',
            `schedule` varchar(50) NOT NULL DEFAULT '',
            `import_type` varchar(50) NOT NULL DEFAULT '',
            `map` text NOT NULL,
            `last_execution` datetime DEFAULT NULL,
            `sequence` int(3) NOT NULL AUTO_INCREMENT,
            PRIMARY KEY (`sequence`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_transaction` (
            `id_trans` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL DEFAULT '0',
            `location` varchar(10) NOT NULL DEFAULT '',
            `date_creation` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_activated` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `paid` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_trans`),
            KEY `id_user` (`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_transaction_info` (
            `id_trans` int(11) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            `id_date` int(11) NOT NULL DEFAULT '0',
            `id_edition` int(11) NOT NULL DEFAULT '0',
            `code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `price` varchar(255) NOT NULL DEFAULT '',
            `activated` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_trans`,`id_course`,`id_date`,`id_edition`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_user` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `userid` varchar(255) NOT NULL DEFAULT '',
            `firstname` varchar(255) NOT NULL DEFAULT '',
            `lastname` varchar(255) NOT NULL DEFAULT '',
            `pass` varchar(255) NOT NULL DEFAULT '',
            `email` varchar(255) NOT NULL DEFAULT '',
            `avatar` varchar(255) NOT NULL DEFAULT '',
            `signature` text NOT NULL,
            `level` int(11) NOT NULL DEFAULT '0',
            `lastenter` datetime DEFAULT NULL,
            `valid` tinyint(1) NOT NULL DEFAULT '1',
            `pwd_expire_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `force_change` tinyint(1) NOT NULL DEFAULT '0',
            `register_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `facebook_id` varchar(255) DEFAULT NULL,
            `twitter_id` varchar(255) DEFAULT NULL,
            `linkedin_id` varchar(255) DEFAULT NULL,
            `google_id` varchar(255) DEFAULT NULL,
            `privacy_policy` tinyint(1) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`idst`),
            UNIQUE KEY `userid` (`userid`),
            UNIQUE KEY `facebook_id` (`facebook_id`),
            UNIQUE KEY `twitter_id` (`twitter_id`),
            UNIQUE KEY `linkedin_id` (`linkedin_id`),
            UNIQUE KEY `google_id` (`google_id`),
            UNIQUE KEY `facebook_id_2` (`facebook_id`),
            UNIQUE KEY `google_id_2` (`google_id`),
            UNIQUE KEY `twitter_id_2` (`twitter_id`),
            UNIQUE KEY `linkedin_id_2` (`linkedin_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `core_user` (`idst`, `userid`, `firstname`, `lastname`, `pass`, `email`, `avatar`, `signature`, `level`, `lastenter`, `valid`, `pwd_expire_at`, `force_change`, `register_date`, `facebook_id`, `twitter_id`, `linkedin_id`, `google_id`, `privacy_policy`) VALUES
        (270, '/Anonymous', '', '', '', '', '', '', 0, '0000-00-00 00:00:00', 0, '0000-00-00 00:00:00', 1, '0000-00-00 00:00:00', NULL, NULL, NULL, NULL, 0);
CREATE TABLE IF NOT EXISTS `core_user_file` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_idst` int(11) NOT NULL DEFAULT '0',
            `type` varchar(20) NOT NULL DEFAULT '',
            `fname` varchar(255) NOT NULL DEFAULT '',
            `real_fname` varchar(255) NOT NULL DEFAULT '',
            `media_url` varchar(255) NOT NULL DEFAULT '',
            `size` int(11) NOT NULL DEFAULT '0',
            `uldate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_user_log_attempt` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `userid` varchar(255) NOT NULL DEFAULT '',
            `attempt_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `attempt_number` int(5) NOT NULL DEFAULT '0',
            `user_ip` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_user_profileview` (
            `id_owner` int(11) NOT NULL DEFAULT '0',
            `id_viewer` int(11) NOT NULL DEFAULT '0',
            `date_view` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_owner`,`id_viewer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_user_temp` (
            `idst` int(11) NOT NULL DEFAULT '0',
            `userid` varchar(255) NOT NULL DEFAULT '',
            `firstname` varchar(100) NOT NULL DEFAULT '',
            `lastname` varchar(100) NOT NULL DEFAULT '',
            `pass` varchar(255) NOT NULL DEFAULT '',
            `email` varchar(255) NOT NULL DEFAULT '',
            `language` varchar(50) NOT NULL DEFAULT '',
            `request_on` datetime DEFAULT '0000-00-00 00:00:00',
            `random_code` varchar(255) NOT NULL DEFAULT '',
            `create_by_admin` int(11) NOT NULL DEFAULT '0',
            `confirmed` tinyint(1) NOT NULL DEFAULT '0',
            `facebook_id` varchar(255) DEFAULT NULL,
            `twitter_id` varchar(255) DEFAULT NULL,
            `linkedin_id` varchar(255) DEFAULT NULL,
            `google_id` varchar(255) DEFAULT NULL,
            `avatar` varchar(255) NOT NULL,
            PRIMARY KEY (`idst`),
            UNIQUE KEY `userid` (`userid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_wiki` (
            `wiki_id` int(11) NOT NULL AUTO_INCREMENT,
            `source_platform` varchar(255) NOT NULL DEFAULT '',
            `public` tinyint(1) NOT NULL DEFAULT '0',
            `language` varchar(50) NOT NULL DEFAULT '',
            `other_lang` text NOT NULL,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `creation_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `page_count` int(11) NOT NULL DEFAULT '0',
            `revision_count` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`wiki_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_wiki_page` (
            `page_id` int(11) NOT NULL AUTO_INCREMENT,
            `page_code` varchar(60) NOT NULL DEFAULT '',
            `parent_id` int(11) NOT NULL DEFAULT '0',
            `page_path` varchar(255) NOT NULL DEFAULT '',
            `lev` int(3) NOT NULL DEFAULT '0',
            `wiki_id` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`page_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 PACK_KEYS=1;
CREATE TABLE IF NOT EXISTS `core_wiki_page_info` (
            `page_id` int(11) NOT NULL DEFAULT '0',
            `language` varchar(50) NOT NULL DEFAULT '',
            `title` varchar(255) NOT NULL DEFAULT '',
            `version` int(11) NOT NULL DEFAULT '0',
            `last_update` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `wiki_id` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`page_id`,`language`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `core_wiki_revision` (
            `wiki_id` int(11) NOT NULL DEFAULT '0',
            `page_id` int(11) NOT NULL DEFAULT '0',
            `version` int(11) NOT NULL DEFAULT '0',
            `language` varchar(50) NOT NULL DEFAULT '0',
            `author` int(11) NOT NULL DEFAULT '0',
            `rev_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `content` longtext NOT NULL,
            PRIMARY KEY (`wiki_id`,`page_id`,`version`,`language`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
UPDATE `core_setting` SET `sequence` = '9' WHERE `core_setting`.`param_name` = 'template_domain';
UPDATE `core_setting` SET `regroup` = '8' WHERE `core_setting`.`param_name` = 'google_stat_in_lms';
UPDATE `core_setting` SET `regroup` = '8' WHERE `core_setting`.`param_name` = 'google_stat_code';
UPDATE `core_setting` SET `sequence` = '26' WHERE `core_setting`.`param_name` = 'maintenance_pw';
UPDATE `core_setting` SET `sequence` = '27' WHERE `core_setting`.`param_name` = 'file_upload_whitelist';
UPDATE `core_setting` SET `sequence` = '28' WHERE `core_setting`.`param_name` = 'google_stat_code';
UPDATE `core_setting` SET `sequence` = '29' WHERE `core_setting`.`param_name` = 'google_stat_in_lms';
UPDATE `core_setting` SET `pack` = 'google' WHERE `core_setting`.`param_name` = 'google_stat_code';
UPDATE `core_setting` SET `pack` = 'google' WHERE `core_setting`.`param_name` = 'google_stat_in_lms';
UPDATE `core_setting` SET `sequence` = '30' WHERE `core_setting`.`param_name` = 'Clear_Twig_Cache';
UPDATE `core_setting` SET `regroup` = '4' WHERE `core_setting`.`param_name` = 'paypal_mail';
UPDATE `core_setting` SET `regroup` = '4' WHERE `core_setting`.`param_name` = 'paypal_currency';
UPDATE `core_setting` SET `regroup` = '4' WHERE `core_setting`.`param_name` = 'currency_symbol';
UPDATE `core_setting` SET `regroup` = '4' WHERE `core_setting`.`param_name` = 'paypal_sandbox';
UPDATE `core_setting` SET `pack` = '0' WHERE `core_setting`.`param_name` = 'kb_filter_by_user_access';
UPDATE `core_setting` SET `pack` = '0' WHERE `core_setting`.`param_name` = 'kb_show_uncategorized';
UPDATE `core_setting` SET `sequence` = '14' WHERE `core_setting`.`param_name` = 'paypal_mail';
UPDATE `core_setting` SET `sequence` = '15' WHERE `core_setting`.`param_name` = 'paypal_currency';
UPDATE `core_setting` SET `sequence` = '16' WHERE `core_setting`.`param_name` = 'currency_symbol';
UPDATE `core_setting` SET `sequence` = '17' WHERE `core_setting`.`param_name` = 'paypal_sandbox';
UPDATE `core_setting` SET `pack` = 'ecommerce' WHERE `core_setting`.`param_name` = 'paypal_mail';
UPDATE `core_setting` SET `pack` = 'ecommerce' WHERE `core_setting`.`param_name` = 'paypal_currency';
UPDATE `core_setting` SET `pack` = 'ecommerce' WHERE `core_setting`.`param_name` = 'currency_symbol';
UPDATE `core_setting` SET `pack` = 'ecommerce' WHERE `core_setting`.`param_name` = 'paypal_sandbox';
DELETE FROM `core_lang_text` WHERE `core_lang_text`.`id_text` = (SELECT clt.`id_text` FROM (SELECT * FROM `core_lang_text`) AS clt WHERE clt.`text_key` = '_ASK_FOR_TREE_COURSE_CODE');
UPDATE `core_setting` SET `sequence` = '1' WHERE `core_setting`.`param_name` = 'page_title';
UPDATE `core_setting` SET `sequence` = '2' WHERE `core_setting`.`param_name` = 'url';
UPDATE `core_setting` SET `sequence` = '3' WHERE `core_setting`.`param_name` = 'default_language';
UPDATE `core_setting` SET `sequence` = '4' WHERE `core_setting`.`param_name` = 'defaultTemplate';
UPDATE `core_setting` SET `sequence` = '1' WHERE `core_setting`.`param_name` = 'sender_event';
UPDATE `core_setting` SET `sequence` = '2' WHERE `core_setting`.`param_name` = 'use_sender_aclname';
UPDATE `core_setting` SET `sequence` = '6' WHERE `core_setting`.`param_name` = 'hteditor';
UPDATE `core_setting` SET `sequence` = '7' WHERE `core_setting`.`param_name` = 'owned_by';
UPDATE `core_setting` SET `regroup` = '8' WHERE `core_setting`.`param_name` = 'ttlSession';
UPDATE `core_setting` SET `regroup` = '8' WHERE `core_setting`.`param_name` = 'Clear_Twig_Cache';
UPDATE `core_setting` SET `sequence` = '27' WHERE `core_setting`.`param_name` = 'Clear_Twig_Cache';
UPDATE `core_setting` SET `pack` = 'twig_cache' WHERE `core_setting`.`param_name` = 'Clear_Twig_Cache';
UPDATE `core_setting` SET `sequence` = '6' WHERE `core_setting`.`param_name` = 'pass_algorithm';
UPDATE `core_setting` SET `pack` = 'register' WHERE `core_setting`.`param_name` = 'orgchart_singlenode';
UPDATE `core_setting` SET `pack` = 'register' WHERE `core_setting`.`param_name` = 'custom_fields_mandatory_for_admin';
UPDATE `core_setting` SET `regroup` = '9' WHERE `core_setting`.`param_name` = 'ldap_server';
UPDATE `core_setting` SET `regroup` = '9' WHERE `core_setting`.`param_name` = 'ldap_user_string';
UPDATE `core_setting` SET `regroup` = '9' WHERE `core_setting`.`param_name` = 'ldap_used';
UPDATE `core_setting` SET `regroup` = '9' WHERE `core_setting`.`param_name` = 'ldap_port';
UPDATE `core_setting` SET `sequence` = '1' WHERE `core_setting`.`param_name` = 'ldap_port';
UPDATE `core_setting` SET `sequence` = '2' WHERE `core_setting`.`param_name` = 'ldap_used';
UPDATE `core_setting` SET `sequence` = '3' WHERE `core_setting`.`param_name` = 'ldap_server';
UPDATE `core_setting` SET `sequence` = '5' WHERE `core_setting`.`param_name` = 'sso_token';
UPDATE `core_setting` SET `sequence` = '6' WHERE `core_setting`.`param_name` = 'sso_secret';
UPDATE `core_setting` SET `sequence` = '7' WHERE `core_setting`.`param_name` = 'use_rest_api';
UPDATE `core_setting` SET `sequence` = '8' WHERE `core_setting`.`param_name` = 'rest_auth_code';
UPDATE `core_setting` SET `sequence` = '9' WHERE `core_setting`.`param_name` = 'rest_auth_method';
UPDATE `core_setting` SET `sequence` = '10' WHERE `core_setting`.`param_name` = 'rest_auth_update';
UPDATE `core_setting` SET `sequence` = '11' WHERE `core_setting`.`param_name` = 'rest_auth_api_key';
UPDATE `core_setting` SET `sequence` = '12' WHERE `core_setting`.`param_name` = 'rest_auth_lifetime';
UPDATE `core_setting` SET `sequence` = '13' WHERE `core_setting`.`param_name` = 'rest_auth_api_secret';
INSERT IGNORE INTO `core_setting` (`param_name`, `param_value`, `value_type`, `max_size`, `pack`, `regroup`, `sequence`, `param_load`, `hide_in_modify`, `extra_info`)
        VALUES ('report_persistence_days', '30', 'int', '4', 'report_settings', '8', '990', '1', '0', '');
INSERT IGNORE INTO `core_setting` (`param_name`, `param_value`, `value_type`, `max_size`, `pack`, `regroup`, `sequence`, `param_load`, `hide_in_modify`, `extra_info`)
        VALUES ('report_max_email_size_MB', '0', 'int', '4', 'report_settings', '8', '991', '1', '0', '');
INSERT IGNORE INTO `core_setting` (`param_name`, `param_value`, `value_type`, `max_size`, `pack`, `regroup`, `sequence`, `param_load`, `hide_in_modify`, `extra_info`)
        VALUES ('report_storage_folder', '/files/common/report/', 'string', '255', 'report_settings', '8', '992', '1', '0', '');
INSERT IGNORE INTO `core_setting` (`param_name`, `param_value`, `value_type`, `max_size`, `pack`, `regroup`, `sequence`, `param_load`, `hide_in_modify`, `extra_info`)
        VALUES ('use_immediate_report', 'off', 'enum', '3', 'report_settings', '8', '993', '1', '0', '');
ALTER TABLE `core_lang_translation`
        ADD CONSTRAINT `core_lang_translation_ibfk_1` FOREIGN KEY (`lang_code`) REFERENCES `core_lang_language` (`lang_code`) ON DELETE CASCADE ON UPDATE CASCADE,
        ADD CONSTRAINT `core_lang_translation_ibfk_2` FOREIGN KEY (`id_text`) REFERENCES `core_lang_text` (`id_text`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `core_role`
        ADD CONSTRAINT `core_role_ibfk_1` FOREIGN KEY (`idPlugin`) REFERENCES `core_plugin` (`plugin_id`) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE `core_role_members`
        ADD CONSTRAINT `core_role_members_ibfk_1` FOREIGN KEY (`idst`) REFERENCES `core_role` (`idst`) ON DELETE CASCADE ON UPDATE CASCADE;

-- Version Formalms\Migrations\Version20220815000002
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
CREATE TABLE IF NOT EXISTS `learning_advice` (
            `idAdvice` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `posted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `author` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `important` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idAdvice`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_adviceuser` (
            `idAdvice` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `archivied` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idAdvice`,`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_assessment_rule` (
            `rule_id` int(11) NOT NULL AUTO_INCREMENT,
            `test_id` int(11) NOT NULL DEFAULT '0',
            `category_id` int(11) NOT NULL DEFAULT '0',
            `from_score` double NOT NULL DEFAULT '0',
            `to_score` double NOT NULL DEFAULT '0',
            `competences_list` text,
            `courses_list` text,
            `feedback_txt` text,
            PRIMARY KEY (`rule_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_assessment_user` (
            `id_assessment` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `type_of` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_assessment`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_calendar` (
            `id` bigint(20) NOT NULL DEFAULT '0',
            `idCourse` int(11) DEFAULT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_catalogue` (
            `idCatalogue` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`idCatalogue`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_catalogue_entry` (
            `idCatalogue` int(11) NOT NULL DEFAULT '0',
            `idEntry` int(11) NOT NULL DEFAULT '0',
            `type_of_entry` enum('course','coursepath') NOT NULL DEFAULT 'course',
            PRIMARY KEY (`idCatalogue`,`idEntry`,`type_of_entry`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_catalogue_member` (
            `idCatalogue` int(11) NOT NULL DEFAULT '0',
            `idst_member` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCatalogue`,`idst_member`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_category` (
            `idCategory` int(11) NOT NULL AUTO_INCREMENT,
            `idParent` int(11) DEFAULT '0',
            `lev` int(11) NOT NULL DEFAULT '0',
            `path` text NOT NULL,
            `description` text NOT NULL,
            `iLeft` int(5) NOT NULL DEFAULT '0',
            `iRight` int(5) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCategory`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_certificate` (
            `id_certificate` int(11) NOT NULL AUTO_INCREMENT,
            `code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `base_language` varchar(255) NOT NULL DEFAULT '',
            `cert_structure` text NOT NULL,
            `orientation` enum('P','L') NOT NULL DEFAULT 'P',
            `bgimage` varchar(255) NOT NULL DEFAULT '',
            `meta` tinyint(1) NOT NULL DEFAULT '0',
            `user_release` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_certificate`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_certificate` (`id_certificate`, `code`, `name`, `description`, `base_language`, `cert_structure`, `orientation`, `bgimage`, `meta`, `user_release`) VALUES
            (2, '0000', 'Certificate sample', 
            'Lorem ipsum dolor sit amet, consectetur adipiscing elit.<br />', 'english', 
            '<table style="margin-left: auto; margin-right: auto;" border="0">
<tbody>
<tr>
<td>&nbsp;&nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp;&nbsp;</td>
<td style="text-align: center;" colspan="2"><span style="font-size: 65px;"><br /><br /><br /><br /><br /><br /><br />This certificate is awarded to<strong><strong><br />[display_name]<br /></strong><br /><br /><br /></strong>In recognition of your completion of the training course<strong><br />[course_name]<br /><br /><br /><br /><br /><br /></strong></span></td>
<td>&nbsp;&nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp; &nbsp;</td>
</tr>
<tr>
<td>&nbsp;</td>
<td>&nbsp;</td>
<td style="text-align: right;"><span style="line-height: 19px; font-size: small;"><strong><br /></strong></span></td>
<td><span style="font-size: x-large;"><strong>[theacher_list]</strong></span><br /><span style="font-size: x-large;">The Instructor/s</span></td>
</tr>
</tbody>
</table>
<br />',
             'L', 'certificate_sample.jpg', 0, 1);
CREATE TABLE IF NOT EXISTS `learning_certificate_assign` (
            `id_certificate` int(11) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `on_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `cert_file` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_certificate`,`id_course`,`id_user`),
            KEY `id_course` (`id_course`),
            KEY `id_user` (`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_certificate_course` (
            `id_certificate` int(11) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            `available_for_status` tinyint(1) NOT NULL DEFAULT '0',
            `point_required` int(11) NOT NULL DEFAULT '0',
            `minutes_required` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_certificate`,`id_course`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_aggregated_cert_metadata` (
            `idAssociation` int(11) NOT NULL AUTO_INCREMENT,
            `idCertificate` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` longtext NOT NULL,
            PRIMARY KEY (`idAssociation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_aggregated_cert_assign` (
            `idUser` int(11) NOT NULL DEFAULT 0,
            `idCertificate` int(11) NOT NULL DEFAULT 0,
            `idAssociation` int(11) NOT NULL,
            `on_date` datetime DEFAULT NULL,
            `cert_file` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idUser`,`idCertificate`,`idAssociation`) USING BTREE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_aggregated_cert_course` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `idAssociation` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `idCourseEdition` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `idAssociation` (`idAssociation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_aggregated_cert_coursepath` (
            `id` int(11) NOT NULL AUTO_INCREMENT,             
            `idAssociation` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCoursePath` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`),
            KEY `idAssociation` (`idAssociation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_certificate_tags` (
            `file_name` varchar(255) NOT NULL DEFAULT '',
            `class_name` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`file_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_certificate_tags` (`file_name`, `class_name`) VALUES
            ('certificate.course.php', 'CertificateSubs_Course'),
            ('certificate.misc.php', 'CertificateSubs_Misc'),
            ('certificate.user.php', 'CertificateSubs_User'),
            ('certificate.userstat.php', 'CertificateSubs_UserStat');
CREATE TABLE IF NOT EXISTS `learning_classroom` (
            `idClassroom` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `location_id` int(11) NOT NULL DEFAULT '0',
            `room` varchar(255) NOT NULL DEFAULT '',
            `street` varchar(255) NOT NULL DEFAULT '',
            `city` varchar(255) NOT NULL DEFAULT '',
            `state` varchar(255) NOT NULL DEFAULT '',
            `zip_code` varchar(255) NOT NULL DEFAULT '',
            `phone` varchar(255) NOT NULL DEFAULT '',
            `fax` varchar(255) NOT NULL DEFAULT '',
            `capacity` varchar(255) NOT NULL DEFAULT '',
            `disposition` text NOT NULL,
            `instrument` text NOT NULL,
            `available_instrument` text NOT NULL,
            `note` text NOT NULL,
            `responsable` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idClassroom`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_classroom_calendar` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `classroom_id` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `owner` int(11) NOT NULL DEFAULT '0',
            `start_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `end_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_class_location` (
            `location_id` int(11) NOT NULL AUTO_INCREMENT,
            `location` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_comment_ajax` (
            `id_comment` int(11) NOT NULL AUTO_INCREMENT,
            `resource_type` varchar(50) NOT NULL DEFAULT '',
            `external_key` varchar(200) NOT NULL DEFAULT '',
            `id_author` int(11) NOT NULL DEFAULT '0',
            `posted_on` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `textof` text NOT NULL,
            `history_tree` varchar(255) NOT NULL DEFAULT '',
            `id_parent` int(11) NOT NULL DEFAULT '0',
            `moderated` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_comment`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_commontrack` (
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `dateAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `status` varchar(20) NOT NULL DEFAULT '',
            `firstAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `first_complete` datetime DEFAULT NULL,
            `last_complete` datetime DEFAULT NULL,
            PRIMARY KEY (`idTrack`,`objectType`),
            KEY `idReference` (`idReference`),
            KEY `idUser` (`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_communication` (
            `id_comm` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `publish_date` date NOT NULL DEFAULT '0000-00-00',
            `type_of` varchar(15) NOT NULL DEFAULT '',
            `id_resource` int(11) NOT NULL DEFAULT '0',
            `id_category` int(11) unsigned NOT NULL DEFAULT '0',
            `id_course` int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_comm`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_communication_access` (
            `id_comm` int(11) NOT NULL DEFAULT '0',
            `idst` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_comm`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_communication_category` (
            `id_category` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `id_parent` int(11) unsigned NOT NULL DEFAULT '0',
            `level` int(11) unsigned NOT NULL DEFAULT '0',
            `iLeft` int(11) unsigned NOT NULL DEFAULT '0',
            `iRight` int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_category`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_communication_category_lang` (
            `id_category` int(10) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `translation` varchar(255) NOT NULL DEFAULT '',
            description text not null,
            PRIMARY KEY (`id_category`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS learning_communication_lang (
            id_comm int,
            lang_code varchar(255),
            title varchar(255),
            description text not null
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_communication_track` (
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `dateAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `status` varchar(20) NOT NULL DEFAULT '',
            `firstAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idReference`,`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence` (
            `id_competence` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_category` int(10) unsigned NOT NULL DEFAULT '0',
            `type` enum('score','flag') NOT NULL DEFAULT 'score',
            `score` float NOT NULL DEFAULT '0',
            `typology` enum('skill','attitude','knowledge') NOT NULL DEFAULT 'skill',
            `expiration` int(10) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_competence`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_category` (
            `id_category` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_parent` int(10) unsigned NOT NULL DEFAULT '0',
            `level` int(10) unsigned NOT NULL DEFAULT '0',
            `iLeft` int(10) unsigned NOT NULL DEFAULT '0',
            `iRight` int(10) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_category`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_category_lang` (
            `id_category` int(10) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`id_category`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_course` (
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `id_course` int(10) unsigned NOT NULL DEFAULT '0',
            `score` float NOT NULL DEFAULT '0',
            `retraining` tinyint(3) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_competence`,`id_course`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_lang` (
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`id_competence`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_required` (
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `idst` int(10) unsigned NOT NULL DEFAULT '0',
            `type_of` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_competence`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_track` (
            `id_track` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `id_user` int(10) unsigned NOT NULL DEFAULT '0',
            `operation` varchar(255) NOT NULL DEFAULT '',
            `id_course` int(11) NOT NULL DEFAULT '0',
            `assigned_by` int(11) NOT NULL DEFAULT '0',
            `date_assignment` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `score_assigned` float NOT NULL DEFAULT '0',
            `score_total` float NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_track`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_competence_user` (
            `id_competence` int(10) unsigned NOT NULL DEFAULT '0',
            `id_user` int(10) unsigned NOT NULL DEFAULT '0',
            `score_got` float NOT NULL DEFAULT '0',
            `last_assign_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_competence`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course` (
            `idCourse` int(11) NOT NULL AUTO_INCREMENT,
            `idCategory` int(11) NOT NULL DEFAULT 0,
            `code` varchar(50) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `name` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `box_description` text CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL,
            `description` text CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL,
            `lang_code` varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `status` int(1) NOT NULL DEFAULT 0,
            `level_show_user` int(11) NOT NULL DEFAULT 0,
            `subscribe_method` tinyint(1) NOT NULL DEFAULT 0,
            `linkSponsor` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `imgSponsor` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `img_course` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `img_material` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `img_othermaterial` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `course_demo` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `mediumTime` int(10) UNSIGNED NOT NULL DEFAULT 0,
            `permCloseLO` tinyint(1) NOT NULL DEFAULT 0,
            `userStatusOp` int(11) NOT NULL DEFAULT 0,
            `difficult` enum('veryeasy','easy','medium','difficult','verydifficult') CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT 'medium',
            `show_progress` tinyint(1) NOT NULL DEFAULT 1,
            `show_time` tinyint(1) NOT NULL DEFAULT 0,
            `show_who_online` tinyint(1) NOT NULL DEFAULT 0,
            `show_extra_info` tinyint(1) NOT NULL DEFAULT 0,
            `show_rules` tinyint(1) NOT NULL DEFAULT 0,
            `date_begin` date NOT NULL DEFAULT '0000-00-00',
            `date_end` date NOT NULL DEFAULT '0000-00-00',
            `hour_begin` varchar(5) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `hour_end` varchar(5) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `valid_time` int(10) NOT NULL DEFAULT 0,
            `max_num_subscribe` int(11) NOT NULL DEFAULT 0,
            `min_num_subscribe` int(11) NOT NULL DEFAULT 0,
            `max_sms_budget` double NOT NULL DEFAULT 0,
            `selling` tinyint(1) NOT NULL DEFAULT 0,
            `prize` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `course_type` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT 'elearning',
            `policy_point` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `point_to_all` int(10) NOT NULL DEFAULT 0,
            `course_edition` tinyint(1) NOT NULL DEFAULT 0,
            `classrooms` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `certificates` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `create_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `security_code` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `imported_from_connection` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NULL DEFAULT NULL,
            `course_quota` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '-1',
            `used_space` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '0',
            `course_vote` double NOT NULL DEFAULT 0,
            `allow_overbooking` tinyint(1) NOT NULL DEFAULT 0,
            `can_subscribe` tinyint(1) NOT NULL DEFAULT 0,
            `sub_start_date` datetime NULL DEFAULT NULL,
            `sub_end_date` datetime NULL DEFAULT NULL,
            `advance` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `autoregistration_code` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '',
            `direct_play` tinyint(1) NOT NULL DEFAULT 0,
            `use_logo_in_courselist` tinyint(1) NOT NULL DEFAULT 0,
            `show_result` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
            `credits` int(11) NOT NULL DEFAULT 0,
            `auto_unsubscribe` tinyint(1) NOT NULL DEFAULT 0,
            `unsubscribe_date_limit` datetime NULL DEFAULT NULL,
            `id_menucustom` int(11) NULL DEFAULT NULL,
            `sendCalendar` tinyint(1) NULL DEFAULT 0,
            `calendarId` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL,
            PRIMARY KEY (`idCourse`) USING BTREE,
            INDEX `fk_menucustom`(`id_menucustom`) USING BTREE
            ) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8 COLLATE = utf8_general_ci ROW_FORMAT = Dynamic;
CREATE TABLE IF NOT EXISTS `learning_coursepath` (
            `id_path` int(11) NOT NULL AUTO_INCREMENT,
            `path_code` varchar(255) NOT NULL DEFAULT '',
            `path_name` varchar(255) NOT NULL DEFAULT '',
            `path_descr` text NOT NULL,
            `subscribe_method` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_path`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_coursepath_courses` (
            `id_path` int(11) NOT NULL DEFAULT '0',
            `id_item` int(11) NOT NULL DEFAULT '0',
            `in_slot` int(11) NOT NULL DEFAULT '0',
            `prerequisites` text NOT NULL,
            `sequence` int(3) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_path`,`id_item`,`in_slot`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_coursepath_user` (
            `id_path` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `waiting` tinyint(1) NOT NULL DEFAULT '0',
            `course_completed` int(3) NOT NULL DEFAULT '0',
            `date_assign` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `subscribed_by` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_path`,`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_coursereport` (
            `id_report` int(11) NOT NULL AUTO_INCREMENT,
            `id_course` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `max_score` float NOT NULL DEFAULT '0',
            `required_score` float NOT NULL DEFAULT '0',
            `weight` int(3) NOT NULL DEFAULT '0',
            `show_to_user` enum('true','false') NOT NULL DEFAULT 'true',
            `use_for_final` enum('true','false') NOT NULL DEFAULT 'true',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `source_of` enum('test','activity','scorm','final_vote','scoitem') NOT NULL DEFAULT 'test',
            `id_source` varchar(255) NOT NULL DEFAULT '0',
            `show_in_detail` tinyint(1) NULL DEFAULT 1,
            PRIMARY KEY (`id_report`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_coursereport_score` (
            `id_report` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `date_attempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `score` double(5,2) NOT NULL DEFAULT '0.00',
            `score_status` enum('valid','not_checked','not_passed','passed') NOT NULL DEFAULT 'valid',
            `comment` text NOT NULL,
            PRIMARY KEY (`id_report`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_courseuser` (
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `edition_id` int(11) NOT NULL DEFAULT '0',
            `level` int(11) NOT NULL DEFAULT '0',
            `date_inscr` datetime DEFAULT NULL,
            `date_first_access` datetime DEFAULT NULL,
            `date_complete` datetime DEFAULT NULL,
            `status` int(1) NOT NULL DEFAULT '0',
            `waiting` tinyint(1) NOT NULL DEFAULT '0',
            `subscribed_by` int(11) NOT NULL DEFAULT '0',
            `rule_log` int(11) DEFAULT NULL,
            `score_given` int(4) DEFAULT NULL,
            `imported_from_connection` varchar(255) DEFAULT NULL,
            `absent` tinyint(1) NOT NULL DEFAULT '0',
            `cancelled_by` int(11) NOT NULL DEFAULT '0',
            `new_forum_post` int(11) NOT NULL DEFAULT '0',
            `date_begin_validity` datetime DEFAULT NULL,
            `date_expire_validity` datetime DEFAULT NULL,
            `requesting_unsubscribe` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `requesting_unsubscribe_date` datetime DEFAULT NULL,
            PRIMARY KEY (`idUser`,`idCourse`,`edition_id`),
            KEY `idCourse` (`idCourse`),
            KEY `idUser` (`idUser`),
            INDEX `courseuser_course_idx` (`idCourse`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_date` (
            `id_date` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_course` int(10) unsigned NOT NULL DEFAULT '0',
            `code` varchar(255) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `max_par` int(11) NOT NULL DEFAULT '0',
            `price` varchar(255) NOT NULL DEFAULT '0',
            `overbooking` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `test_type` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `status` int(10) unsigned NOT NULL DEFAULT '0',
            `medium_time` int(11) NOT NULL DEFAULT '0',
            `sub_start_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `sub_end_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `unsubscribe_date_limit` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `calendarId` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_date`),
            KEY `id_course` (`id_course`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_date_day` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_day` int(11) NOT NULL DEFAULT 0,
            `id_date` int(11) NOT NULL DEFAULT 0,
            `classroom` int(11) UNSIGNED NOT NULL DEFAULT 0,
            `date_begin` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_end` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `pause_begin` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `pause_end` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `calendarId` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL,
            `deleted` tinyint(1) NULL DEFAULT 0,
            `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`) USING BTREE,
            INDEX `id_day_date`(`id_day`, `id_date`) USING BTREE
            ) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8 COLLATE = utf8_general_ci ROW_FORMAT = Dynamic;
CREATE TABLE IF NOT EXISTS `learning_course_date_presence` (
            `day` date NOT NULL DEFAULT '0000-00-00',
            `id_date` int(11) unsigned NOT NULL DEFAULT '0',
            `id_user` int(11) unsigned NOT NULL DEFAULT '0',
            `id_day` int(11) unsigned NOT NULL DEFAULT '0',
            `presence` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `score` varchar(255) DEFAULT NULL,
            `note` text NOT NULL,
            PRIMARY KEY (`day`,`id_date`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_date_user` (
            `id_date` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `date_subscription` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_complete` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `presence` mediumtext,
            `subscribed_by` int(10) unsigned NOT NULL DEFAULT '0',
            `overbooking` int(10) DEFAULT '0',
            `requesting_unsubscribe` tinyint(1) unsigned DEFAULT NULL,
            `requesting_unsubscribe_date` datetime DEFAULT NULL,
            PRIMARY KEY (`id_date`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_editions` (
            `id_edition` int(11) NOT NULL AUTO_INCREMENT,
            `id_course` int(11) NOT NULL DEFAULT '0',
            `code` varchar(50) NOT NULL DEFAULT '',
            `name` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `status` int(1) NOT NULL DEFAULT '0',
            `date_begin` date NOT NULL DEFAULT '0000-00-00',
            `date_end` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `max_num_subscribe` int(11) NOT NULL DEFAULT '0',
            `min_num_subscribe` int(11) NOT NULL DEFAULT '0',
            `price` varchar(255) NOT NULL DEFAULT '',
            `overbooking` tinyint(1) NOT NULL DEFAULT '0',
            `can_subscribe` tinyint(1) NOT NULL DEFAULT '0',
            `sub_date_begin` date NOT NULL DEFAULT '0000-00-00',
            `sub_date_end` date NOT NULL DEFAULT '0000-00-00',
            PRIMARY KEY (`id_edition`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_editions_user` (
            `id_edition` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `date_subscription` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_complete` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `subscribed_by` int(10) unsigned NOT NULL DEFAULT '0',
            `requesting_unsubscribe` tinyint(1) unsigned DEFAULT NULL,
            `requesting_unsubscribe_date` datetime DEFAULT NULL,
            PRIMARY KEY (`id_edition`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_course_file` (
            `id_file` int(11) NOT NULL AUTO_INCREMENT,
            `id_course` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `path` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_file`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_faq` (
            `idFaq` int(11) NOT NULL AUTO_INCREMENT,
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `question` varchar(255) NOT NULL DEFAULT '',
            `title` varchar(255) NOT NULL DEFAULT '',
            `keyword` text NOT NULL,
            `answer` text NOT NULL,
            `sequence` int(5) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idFaq`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_faq_cat` (
            `idCategory` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `author` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCategory`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forum` (
            `idForum` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `num_thread` int(11) NOT NULL DEFAULT '0',
            `num_post` int(11) NOT NULL DEFAULT '0',
            `last_post` int(11) NOT NULL DEFAULT '0',
            `locked` tinyint(1) NOT NULL DEFAULT '0',
            `sequence` int(5) NOT NULL DEFAULT '0',
            `emoticons` varchar(255) NOT NULL DEFAULT '',
            `max_threads` int(11) NULL DEFAULT 0,
            `threads_are_private` tinyint(1) NULL DEFAULT 0,
            PRIMARY KEY (`idForum`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forummessage` (
            `idMessage` int(11) NOT NULL AUTO_INCREMENT,
            `idThread` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `answer_tree` text NOT NULL,
            `title` varchar(255) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            `posted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `author` int(11) NOT NULL DEFAULT '0',
            `generator` tinyint(1) NOT NULL DEFAULT '0',
            `attach` varchar(255) NOT NULL DEFAULT '',
            `locked` tinyint(1) NOT NULL DEFAULT '0',
            `modified_by` int(11) NOT NULL DEFAULT '0',
            `modified_by_on` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idMessage`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forumthread` (
            `idThread` int(11) NOT NULL AUTO_INCREMENT,
            `id_edition` int(11) NOT NULL DEFAULT '0',
            `idForum` int(11) NOT NULL DEFAULT '0',
            `posted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `title` varchar(255) NOT NULL DEFAULT '',
            `author` int(11) NOT NULL DEFAULT '0',
            `num_post` int(11) NOT NULL DEFAULT '0',
            `num_view` int(5) NOT NULL DEFAULT '0',
            `last_post` int(11) NOT NULL DEFAULT '0',
            `locked` tinyint(1) NOT NULL DEFAULT '0',
            `erased` tinyint(1) NOT NULL DEFAULT '0',
            `emoticons` varchar(255) NOT NULL DEFAULT '',
            `rilevantForum` tinyint(1) NOT NULL DEFAULT '0',
            `privateThread` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idThread`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forum_access` (
            `idForum` int(11) NOT NULL DEFAULT '0',
            `idMember` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idForum`,`idMember`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forum_notifier` (
            `id_notify` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `notify_is_a` enum('forum','thread') NOT NULL DEFAULT 'forum',
            PRIMARY KEY (`id_notify`,`id_user`,`notify_is_a`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_forum_timing` (
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `last_access` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idUser`,`idCourse`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_games` (
            `id_game` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `start_date` date NOT NULL DEFAULT '0000-00-00',
            `end_date` date NOT NULL DEFAULT '0000-00-00',
            `type_of` varchar(15) NOT NULL DEFAULT '',
            `id_resource` int(11) NOT NULL DEFAULT '0',
            `play_chance` varchar(45) NOT NULL DEFAULT '',
            PRIMARY KEY (`id_game`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_games_access` (
            `id_game` int(11) NOT NULL DEFAULT '0',
            `idst` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_game`,`idst`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_games_track` (
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `dateAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `status` varchar(20) NOT NULL DEFAULT '',
            `firstAttempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `current_score` int(11) DEFAULT NULL,
            `max_score` int(11) DEFAULT NULL,
            `num_attempts` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idTrack`,`objectType`),
            KEY `idReference` (`idReference`),
            KEY `idUser` (`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_glossary` (
            `idGlossary` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(150) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `author` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idGlossary`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_glossaryterm` (
            `idTerm` int(11) NOT NULL AUTO_INCREMENT,
            `idGlossary` int(11) NOT NULL DEFAULT '0',
            `term` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`idTerm`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_homerepo` (
            `idRepo` int(11) NOT NULL AUTO_INCREMENT,
            `idParent` int(11) NOT NULL DEFAULT '0',
            `path` varchar(255) NOT NULL DEFAULT '',
            `lev` int(10) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `idResource` int(11) NOT NULL DEFAULT '0',
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idAuthor` int(11) NOT NULL DEFAULT '0',
            `version` varchar(8) NOT NULL DEFAULT '',
            `difficult` enum('_VERYEASY','_EASY','_MEDIUM','_DIFFICULT','_VERYDIFFICULT') NOT NULL DEFAULT '_VERYEASY',
            `description` text NOT NULL,
            `language` varchar(50) NOT NULL DEFAULT '',
            `resource` varchar(255) NOT NULL DEFAULT '',
            `objective` text NOT NULL,
            `dateInsert` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `idOwner` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idRepo`),
            KEY `idParent` (`idParent`),
            KEY `path` (`path`),
            KEY `idOwner` (`idOwner`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_htmlfront` (
            `id_course` int(11) NOT NULL DEFAULT '0',
            `textof` text NOT NULL,
            PRIMARY KEY (`id_course`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_htmlpage` (
            `idPage` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(150) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            `author` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idPage`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_htmlpage_attachment` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `idpage` int(11) unsigned NOT NULL,
            `file` varchar(255) NOT NULL,
            `title` varchar(255) NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_instmsg` (
            `id_msg` bigint(20) NOT NULL AUTO_INCREMENT,
            `id_sender` int(11) NOT NULL DEFAULT '0',
            `id_receiver` int(11) NOT NULL DEFAULT '0',
            `msg` text,
            `status` smallint(2) NOT NULL DEFAULT '0',
            `data` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_msg`),
            KEY `id_sender` (`id_sender`,`id_receiver`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_kb_rel` (
            `res_id` int(11) NOT NULL DEFAULT '0',
            `parent_id` varchar(45) NOT NULL DEFAULT '',
            `rel_type` enum('tag','folder') NOT NULL DEFAULT 'tag',
            PRIMARY KEY (`res_id`,`parent_id`,`rel_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_kb_res` (
            `res_id` int(11) NOT NULL AUTO_INCREMENT,
            `r_name` varchar(255) NOT NULL DEFAULT '',
            `original_name` varchar(255) DEFAULT NULL,
            `r_desc` text,
            `r_item_id` int(11) NOT NULL DEFAULT '0',
            `r_type` varchar(45) NOT NULL DEFAULT '',
            `r_env` varchar(45) NOT NULL DEFAULT '',
            `r_env_parent_id` int(11) DEFAULT NULL,
            `r_param` varchar(255) DEFAULT NULL,
            `r_alt_desc` varchar(255) DEFAULT NULL,
            `r_lang` varchar(50) NOT NULL DEFAULT '',
            `force_visible` tinyint(1) NOT NULL DEFAULT '0',
            `is_mobile` tinyint(1) NOT NULL DEFAULT '0',
            `sub_categorize` tinyint(1) NOT NULL DEFAULT '-1',
            `is_categorized` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`res_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_kb_tag` (
            `tag_id` int(11) NOT NULL AUTO_INCREMENT,
            `tag_name` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`tag_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_kb_tree` (
            `node_id` int(11) NOT NULL AUTO_INCREMENT,
            `parent_id` int(11) NOT NULL DEFAULT '0',
            `lev` int(11) NOT NULL DEFAULT '0',
            `iLeft` int(11) NOT NULL DEFAULT '0',
            `iRight` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`node_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_kb_tree_info` (
            `id_dir` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(50) NOT NULL DEFAULT '',
            `node_title` varchar(255) NOT NULL DEFAULT '',
            `node_desc` text
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_label` (
            `id_common_label` int(11) NOT NULL DEFAULT '0',
            `lang_code` varchar(255) NOT NULL DEFAULT '',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` longtext NOT NULL,
            `file_name` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_common_label`,`lang_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_label_course` (
            `id_common_label` int(11) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_common_label`,`id_course`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_light_repo` (
            `id_repository` int(11) NOT NULL AUTO_INCREMENT,
            `id_course` int(11) NOT NULL DEFAULT '0',
            `repo_title` varchar(255) NOT NULL DEFAULT '',
            `repo_descr` text NOT NULL,
            `repo_teacher_alert` boolean default 0,
            PRIMARY KEY (`id_repository`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_light_repo_files` (
            `id_file` int(11) NOT NULL AUTO_INCREMENT,
            `id_repository` int(11) NOT NULL DEFAULT '0',
            `file_name` varchar(255) NOT NULL DEFAULT '',
            `file_descr` text NOT NULL,
            `id_author` int(11) NOT NULL DEFAULT '0',
            `post_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`id_file`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_light_repo_user` (
            `id_repo` int(11) NOT NULL DEFAULT '0',
            `id_user` int(11) NOT NULL DEFAULT '0',
            `last_enter` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `repo_lock` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_repo`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_link` (
            `idLink` int(11) NOT NULL AUTO_INCREMENT,
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `title` varchar(150) NOT NULL DEFAULT '',
            `link_address` varchar(255) NOT NULL DEFAULT '',
            `keyword` text NOT NULL,
            `description` text NOT NULL,
            `sequence` int(5) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idLink`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_link_cat` (
            `idCategory` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(150) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `author` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCategory`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_lo_param` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `idParam` int(11) NOT NULL DEFAULT '0',
            `param_name` varchar(20) NOT NULL DEFAULT '',
            `param_value` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id`),
            UNIQUE KEY `idParam_name` (`idParam`,`param_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_lo_types` (
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `className` varchar(20) NOT NULL DEFAULT '',
            `fileName` varchar(50) NOT NULL DEFAULT '',
            `classNameTrack` varchar(255) NOT NULL DEFAULT '',
            `fileNameTrack` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`objectType`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_lo_types` (`objectType`, `className`, `fileName`, `classNameTrack`, `fileNameTrack`) VALUES
            ('faq', 'Learning_Faq', 'learning.faq.php', 'Track_Faq', 'track.faq.php'),
            ('glossary', 'Learning_Glossary', 'learning.glossary.php', 'Track_Glossary', 'track.glossary.php'),
            ('htmlpage', 'Learning_Htmlpage', 'learning.htmlpage.php', 'Track_Htmlpage', 'track.htmlpage.php'),
            ('item', 'Learning_Item', 'learning.item.php', 'Track_Item', 'track.item.php'),
            ('link', 'Learning_Link', 'learning.link.php', 'Track_Link', 'track.link.php'),
            ('poll', 'Learning_Poll', 'learning.poll.php', 'Track_Poll', 'track.poll.php'),
            ('scormorg', 'Learning_ScormOrg', 'learning.scorm.php', 'Track_Scormorg', 'track.scorm.php'),
            ('test', 'Learning_Test', 'learning.test.php', 'Track_Test', 'track.test.php');
CREATE TABLE IF NOT EXISTS `learning_materials_lesson` (
            `idLesson` int(11) NOT NULL AUTO_INCREMENT,
            `author` int(11) NOT NULL DEFAULT '0',
            `title` varchar(100) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `path` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idLesson`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_materials_track` (
            `idTrack` int(11) NOT NULL AUTO_INCREMENT,
            `idResource` int(11) NOT NULL DEFAULT '0',
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idTrack`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_menucourse_main` (
            `idMain` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `name` varchar(255) NOT NULL DEFAULT '',
            `image` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idMain`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_menucourse_under` (
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `idModule` int(11) NOT NULL DEFAULT '0',
            `idMain` int(11) NOT NULL DEFAULT '0',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `my_name` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idCourse`,`idModule`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_menucourse_under` (`idCourse`, `idModule`, `idMain`, `sequence`, `my_name`) VALUES
            (0, 1, 0, 1, ''),
            (0, 2, 0, 2, ''),
            (0, 3, 0, 3, ''),
            (0, 4, 0, 4, ''),
            (0, 5, 0, 5, ''),
            (0, 6, 0, 6, ''),
            (0, 7, 0, 2, ''),
            (0, 8, 0, 8, ''),
            (0, 9, 0, 9, ''),
            (0, 32, 0, 4, ''),
            (0, 33, 5, 11, ''),
            (0, 34, 0, 3, ''),
            (0, 35, 1, 1, ''),
            (0, 36, 1, 2, ''),
            (0, 37, 1, 3, ''),
            (0, 38, 1, 4, ''),
            (0, 39, 1, 5, ''),
            (0, 46, 0, 3, '');
CREATE TABLE IF NOT EXISTS `learning_menucustom` (
            `idCustom` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`idCustom`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_menucustom` (`idCustom`, `title`, `description`) VALUES
            (1, 'Standard menu','Menu with standard collaboration features');
CREATE TABLE IF NOT EXISTS `learning_menucustom_main` (
            `idMain` int(11) NOT NULL AUTO_INCREMENT,
            `idCustom` int(11) NOT NULL DEFAULT '0',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `name` varchar(255) NOT NULL DEFAULT '',
            `image` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idMain`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_menucustom_main` (`idMain`, `idCustom`, `sequence`, `name`, `image`) VALUES
            (1, 1, 1, 'Student Area', ''),
            (2, 1, 2, 'Stat Area', ''),
            (3, 1, 3, 'Collaborative Area', ''),
            (4, 1, 4, 'Teacher area', '');
CREATE TABLE IF NOT EXISTS `learning_menucustom_under` (
            `idCustom` int(11) NOT NULL DEFAULT '0',
            `idModule` int(11) NOT NULL DEFAULT '0',
            `idMain` int(11) NOT NULL DEFAULT '0',
            `sequence` int(3) NOT NULL DEFAULT '0',
            `my_name` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idCustom`,`idModule`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_menucustom_under` (`idCustom`, `idModule`, `idMain`, `sequence`, `my_name`) VALUES
            (0, 1, 0, 1, ''),
            (0, 2, 0, 2, ''),
            (0, 3, 0, 3, ''),
            (0, 4, 0, 4, ''),
            (0, 5, 0, 5, ''),
            (0, 6, 0, 6, ''),
            (0, 7, 0, 7, ''),
            (0, 8, 0, 8, ''),
            (0, 9, 0, 9, ''),
            (0, 32, 0, 10, ''),
            (0, 33, 0, 11, ''),
            (1, 25, 1, 1, ''),
            (1, 18, 1, 2, ''),
            (1, 11, 1, 3, ''),
            (1, 13, 1, 4, ''),
            (1, 14, 1, 5, ''),
            (1, 29, 2, 1, ''),
            (1, 30, 2, 2, ''),
            (1, 31, 2, 3, ''),
            (1, 42, 2, 4, ''),
            (1, 17, 3, 1, ''),
            (1, 19, 3, 2, ''),
            (1, 21, 3, 3, ''),
            (1, 22, 3, 4, ''),
            (1, 12, 4, 1, ''),
            (1, 26, 4, 2, ''),
            (1, 27, 4, 3, ''),
            (1, 24, 4, 4, ''),
            (1, 28, 4, 5, '');
CREATE TABLE IF NOT EXISTS `learning_middlearea` (
            `obj_index` varchar(255) NOT NULL DEFAULT '',
            `disabled` tinyint(1) NOT NULL DEFAULT '0',
            `idst_list` text NOT NULL,
            `sequence` INT( 5 ) NOT NULL,
            `is_home` tinyint(4) NOT NULL DEFAULT '0',    
            PRIMARY KEY (`obj_index`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_middlearea` (`obj_index`, `disabled`, `idst_list`, `sequence`, `is_home`) VALUES
            ('credits', 1, 'a:0:{}',0,0),
            ('mo_32', 1, 'a:0:{}',0,0),
            ('mo_33', 1, 'a:0:{}',0,0),
            ('mo_34', 1, 'a:0:{}',0,0),
            ('mo_help', 1, 'a:0:{}',0,0),
            ('tb_elearning', 0, 'a:0:{}', 0,1),
            ('tb_communication', 1, 'a:0:{}',0,0),
            ('tb_coursepath', 1, 'a:0:{}',0,0),
            ('tb_games', 1, 'a:0:{}',0,0),
            ('tb_videoconference', 1, 'a:0:{}',0,0),
            ('tb_kb', 1, 'a:0:{}', 0,0),
            ('tb_home', '1', 'a:0:{}', '0',0),
            ('mo_46', '0', 'a:0:{}', '0',0);
CREATE TABLE IF NOT EXISTS `learning_module` (
            `idModule` int(11) NOT NULL AUTO_INCREMENT,
            `module_name` varchar(255) NOT NULL DEFAULT '',
            `default_op` varchar(255) NOT NULL DEFAULT '',
            `default_name` varchar(255) NOT NULL DEFAULT '',
            `token_associated` varchar(100) NOT NULL DEFAULT '',
            `file_name` varchar(255) NOT NULL DEFAULT '',
            `class_name` varchar(255) NOT NULL DEFAULT '',
            `module_info` varchar(50) NOT NULL DEFAULT '',
            `mvc_path` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`idModule`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_module` (`idModule`, `module_name`, `default_op`, `default_name`, `token_associated`, `file_name`, `class_name`, `module_info`, `mvc_path`) VALUES
            (1, 'course', '', '_MYCOURSES', 'view', '', '', 'all', 'elearning/show'),
            (3, 'profile', 'profile', '_PROFILE', 'view', 'class.profile.php', 'Module_Profile', '_user', ''),
            (7, 'mycertificate', 'mycertificate', '_MY_CERTIFICATE', 'view', 'class.mycertificate.php', 'Module_MyCertificate', 'all', ''),
            (10, 'course', 'infocourse', '_INFCOURSE', 'view_info', 'class.course.php', 'Module_Course', '', 'lms/course/infocourse'),
            (11, 'advice', 'advice', '_ADVICE', 'view', 'class.advice.php', 'Module_Advice', '', ''),
            (12, 'storage', 'display', '_STORAGE', 'view', 'class.storage.php', 'Module_Storage', '', 'lms/lomanager/show'),
            (13, 'calendar', 'calendar', '_CALENDAR', 'view', 'class.calendar.php', 'Module_Calendar', '', ''),
            (14, 'gradebook', 'showgrade', '_GRADEBOOK', 'view', 'class.gradebook.php', 'Module_Gradebook', '', ''),
            (15, 'notes', 'notes', '_NOTES', 'view', 'class.notes.php', 'Module_Notes', '', ''),
            (16, 'reservation', 'reservation', '_RESERVATION', 'view', 'class.reservation.php', 'Module_Reservation', '', ''),
            (17, 'light_repo', 'repolist', '_LIGHT_REPO', 'view', 'class.light_repo.php', 'Module_Light_Repo', '', ''),
            (18, 'htmlfront', 'showhtml', '_HTMLFRONT', 'view', 'class.htmlfront.php', 'Module_Htmlfront', '', ''),
            (19, 'forum', 'forum', '_FORUM', 'view', 'class.forum.php', 'Module_Forum', '', ''),
            (20, 'wiki', 'main', '_WIKI', 'view', 'class.wiki.php', 'Module_Wiki', '', ''),
            (22, 'conference', 'list', '_VIDEOCONFERENCE', 'view', 'class.conference.php', 'Module_Conference', '', ''),
            (23, 'project', 'project', '_PROJECT', 'view', 'class.project.php', 'Module_Project', '', ''),
            (24, 'groups', 'groups', '_GROUPS', 'view', 'class.groups.php', 'Module_Groups', '', ''),
            (25, 'organization', 'organization', '_ORGANIZATION', 'view', 'class.organization.php', 'Module_Organization', '', 'lms/lo/show'),
            (26, 'coursereport', 'coursereport', '_COURSEREPORT', 'view', 'class.coursereport.php', 'Module_CourseReport', '', 'lms/coursereport/coursereport'),
            (27, 'newsletter', 'view', '_NEWSLETTER', 'view', 'class.newsletter.php', 'Module_Newsletter', '', ''),
            (28, 'manmenu', 'manmenu', '_MAN_MENU', 'view', 'class.manmenu.php', 'Module_CourseManmenu', '', ''),
            (29, 'statistic', 'statistic', '_STAT', 'view', 'class.statistic.php', 'Module_Statistic', '', ''),
            (30, 'stats', 'statuser', '_STATUSER', 'view_user', 'class.stats.php', 'Module_Stats', '', ''),
            (31, 'stats', 'statcourse', '_STATCOURSE', 'view_course', 'class.stats.php', 'Module_Stats', '', ''),
            (32, 'public_forum', 'forum', '_PUBLIC_FORUM', 'view', 'class.public_forum.php', 'Module_Public_Forum', 'all', ''),
            (34, 'mycompetences', 'mycompetences', '_MYCOMPETENCES', 'view', 'class.mycompetences.php', 'Module_MyCompetences', 'all', ''),
            (40, 'quest_bank', 'main', '_QUEST_BANK', 'view', 'class.quest_bank.php', 'Module_QuestBank', '', ''),
            (42, 'coursestats', 'show', '_COURSESTATS', 'view', '', '', '', 'coursestats/show'),
            (45, 'presence', '', '_PRESENCE', 'view', '', '', '', 'presence/presence'),
            (46, 'course', '', '_CATALOGUE', 'view', '', '', 'all', 'lms/catalog/show');
CREATE TABLE IF NOT EXISTS `learning_news_internal` (
            `idNews` int(11) NOT NULL AUTO_INCREMENT,
            `publish_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `title` varchar(100) NOT NULL DEFAULT '',
            `short_desc` text NOT NULL,
            `long_desc` text NOT NULL,
            `language` varchar(100) NOT NULL DEFAULT '',
            `important` tinyint(1) NOT NULL DEFAULT '0',
            `viewer` longtext NOT NULL,
            PRIMARY KEY (`idNews`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_notes` (
            `idNotes` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `owner` int(11) NOT NULL DEFAULT '0',
            `data` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `title` varchar(150) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            PRIMARY KEY (`idNotes`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_organization` (
            `idOrg` int(11) NOT NULL AUTO_INCREMENT,
            `idParent` int(11) NOT NULL DEFAULT '0',
            `path` varchar(255) NOT NULL DEFAULT '',
            `lev` int(10) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `idResource` int(11) NOT NULL DEFAULT '0',
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idAuthor` int(11) NOT NULL DEFAULT '0',
            `version` varchar(8) NOT NULL DEFAULT '',
            `difficult` enum('_VERYEASY','_EASY','_MEDIUM','_DIFFICULT','_VERYDIFFICULT') NOT NULL DEFAULT '_VERYEASY',
            `description` text NOT NULL,
            `language` varchar(50) NOT NULL DEFAULT '',
            `resource` varchar(255) NOT NULL DEFAULT '',
            `objective` text NOT NULL,
            `dateInsert` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `prerequisites` varchar(255) NOT NULL DEFAULT '',
            `isTerminator` tinyint(4) NOT NULL DEFAULT '0',
            `idParam` int(11) NOT NULL DEFAULT '0',
            `visible` tinyint(4) NOT NULL DEFAULT '1',
            `milestone` enum('start','end','-') NOT NULL DEFAULT '-',
            `width` varchar(4) NOT NULL DEFAULT '',
            `height` varchar(4) NOT NULL DEFAULT '',
            `publish_from` datetime DEFAULT NULL,
            `publish_to` datetime DEFAULT NULL,
            `access` varchar(255) DEFAULT NULL,
            `publish_for` int(1) NOT NULL DEFAULT '0',
            `ignoreScore` TINYINT( 4 ) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idOrg`),
            KEY `idParent` (`idParent`),
            KEY `path` (`path`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_organization_access` (
            `idOrgAccess` int(11) NOT NULL DEFAULT '0',
            `kind` set('user','group') NOT NULL DEFAULT '',
            `value` int(11) NOT NULL DEFAULT '0',
            `params` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`idOrgAccess`,`kind`,`value`),
            KEY `idObject` (`idOrgAccess`),
            KEY `kind` (`kind`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Access to items in area lesson (organization)';
CREATE TABLE IF NOT EXISTS `learning_poll` (
            `id_poll` int(11) NOT NULL AUTO_INCREMENT,
            `author` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            PRIMARY KEY (`id_poll`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_pollquest` (
            `id_quest` int(11) NOT NULL AUTO_INCREMENT,
            `id_poll` int(11) NOT NULL DEFAULT '0',
            `id_category` int(11) NOT NULL DEFAULT '0',
            `type_quest` varchar(255) NOT NULL DEFAULT '',
            `title_quest` text NOT NULL,
            `sequence` int(5) NOT NULL DEFAULT '0',
            `page` int(11) NOT NULL DEFAULT '1',
            PRIMARY KEY (`id_quest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_pollquestanswer` (
            `id_answer` int(11) NOT NULL AUTO_INCREMENT,
            `id_quest` int(11) NOT NULL DEFAULT '0',
            `sequence` int(11) NOT NULL DEFAULT '0',
            `answer` text NOT NULL,
            PRIMARY KEY (`id_answer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_pollquest_extra` (
            `id_quest` int(11) NOT NULL DEFAULT '0',
            `id_answer` int(11) NOT NULL DEFAULT '0',
            `extra_info` text NOT NULL,
            PRIMARY KEY (`id_quest`,`id_answer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_polltrack` (
            `id_track` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL DEFAULT '0',
            `id_reference` int(11) NOT NULL DEFAULT '0',
            `id_poll` int(11) NOT NULL DEFAULT '0',
            `date_attempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `status` enum('valid','not_complete') NOT NULL DEFAULT 'not_complete',
            PRIMARY KEY (`id_track`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_polltrack_answer` (
            `id_track` int(11) NOT NULL DEFAULT '0',
            `id_quest` int(11) NOT NULL DEFAULT '0',
            `id_answer` int(11) NOT NULL DEFAULT '0',
            `more_info` longtext NOT NULL,
            PRIMARY KEY (`id_track`,`id_quest`,`id_answer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `ptitle` varchar(255) NOT NULL DEFAULT '',
            `pgroup` int(11) NOT NULL DEFAULT '0',
            `pprog` tinyint(3) NOT NULL DEFAULT '0',
            `psfiles` tinyint(1) NOT NULL DEFAULT '0',
            `pstasks` tinyint(1) NOT NULL DEFAULT '0',
            `psnews` tinyint(1) NOT NULL DEFAULT '0',
            `pstodo` tinyint(1) NOT NULL DEFAULT '0',
            `psmsg` tinyint(1) NOT NULL DEFAULT '0',
            `cid` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj_files` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pid` int(11) NOT NULL DEFAULT '0',
            `fname` varchar(255) NOT NULL DEFAULT '',
            `ftitle` varchar(255) NOT NULL DEFAULT '',
            `fver` varchar(255) NOT NULL DEFAULT '',
            `fdesc` text NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj_news` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pid` int(11) NOT NULL DEFAULT '0',
            `ntitle` varchar(255) NOT NULL DEFAULT '',
            `ndate` date NOT NULL DEFAULT '0000-00-00',
            `ntxt` text NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj_tasks` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pid` int(11) NOT NULL DEFAULT '0',
            `tprog` tinyint(3) NOT NULL DEFAULT '0',
            `tname` varchar(255) NOT NULL DEFAULT '',
            `tdesc` text NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj_todo` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pid` int(11) NOT NULL DEFAULT '0',
            `ttitle` varchar(255) NOT NULL DEFAULT '',
            `ttxt` text NOT NULL,
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_prj_users` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `pid` int(11) NOT NULL DEFAULT '0',
            `userid` int(11) NOT NULL DEFAULT '0',
            `flag` tinyint(3) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_quest_category` (
            `idCategory` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(100) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            `author` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCategory`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_quest_type` (
            `type_quest` varchar(255) NOT NULL DEFAULT '',
            `type_file` varchar(255) NOT NULL DEFAULT '',
            `type_class` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(3) NOT NULL DEFAULT '0',
            PRIMARY KEY (`type_quest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_quest_type` (`type_quest`, `type_file`, `type_class`, `sequence`) VALUES
            ('associate', 'class.associate.php', 'Associate_Question', 8),
            ('break_page', 'class.break_page.php', 'BreakPage_Question', 10),
            ('choice', 'class.choice.php', 'Choice_Question', 1),
            ('choice_multiple', 'class.choice_multiple.php', 'ChoiceMultiple_Question', 2),
            ('extended_text', 'class.extended_text.php', 'ExtendedText_Question', 3),
            ('inline_choice', 'class.inline_choice.php', 'InlineChoice_Question', 5),
            ('text_entry', 'class.text_entry.php', 'TextEntry_Question', 4),
            ('title', 'class.title.php', 'Title_Question', 9),
            ('upload', 'class.upload.php', 'Upload_Question', 7);
CREATE TABLE IF NOT EXISTS `learning_quest_type_poll` (
            `type_quest` varchar(255) NOT NULL DEFAULT '',
            `type_file` varchar(255) NOT NULL DEFAULT '',
            `type_class` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(3) NOT NULL DEFAULT '0',
            PRIMARY KEY (`type_quest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
INSERT INTO `learning_quest_type_poll` (`type_quest`, `type_file`, `type_class`, `sequence`) VALUES
            ('break_page', 'class.break_page.php', 'BreakPage_QuestionPoll', 7),
            ('choice', 'class.choice.php', 'Choice_QuestionPoll', 1),
            ('choice_multiple', 'class.choice_multiple.php', 'ChoiceMultiple_QuestionPoll', 2),
            ('course_valutation', 'class.course_valutation.php', 'CourseValutation_QuestionPoll', 5),
            ('doc_valutation', 'class.doc_valutation.php', 'DocValutation_QuestionPoll', 4),
            ('extended_text', 'class.extended_text.php', 'ExtendedText_QuestionPoll', 3),
            ('title', 'class.title.php', 'Title_QuestionPoll', 6);
CREATE TABLE IF NOT EXISTS `learning_repo` (
            `idRepo` int(11) NOT NULL AUTO_INCREMENT,
            `idParent` int(11) NOT NULL DEFAULT '0',
            `path` varchar(255) NOT NULL DEFAULT '',
            `lev` int(10) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `objectType` varchar(20) NOT NULL DEFAULT '',
            `idResource` int(11) NOT NULL DEFAULT '0',
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idAuthor` varchar(11) NOT NULL DEFAULT '0',
            `version` varchar(8) NOT NULL DEFAULT '',
            `difficult` enum('_VERYEASY','_EASY','_MEDIUM','_DIFFICULT','_VERYDIFFICULT') NOT NULL DEFAULT '_VERYEASY',
            `description` text NOT NULL,
            `language` varchar(50) NOT NULL DEFAULT '',
            `resource` varchar(255) NOT NULL DEFAULT '',
            `objective` text NOT NULL,
            `dateInsert` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idRepo`),
            KEY `idParent` (`idParent`),
            KEY `path` (`path`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_report` (
            `id_report` int(11) NOT NULL AUTO_INCREMENT,
            `report_name` varchar(255) NOT NULL DEFAULT '',
            `class_name` varchar(255) NOT NULL DEFAULT '',
            `file_name` varchar(255) NOT NULL DEFAULT '',
            `use_user_selection` enum('true','false') NOT NULL DEFAULT 'true',
            `enabled` tinyint(1) unsigned NOT NULL DEFAULT '0',
            
            PRIMARY KEY (`id_report`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_report` (`id_report`, `report_name`, `class_name`, `file_name`, `use_user_selection`, `enabled`) VALUES
            (2, 'user_report', 'Report_User', 'class.report_user.php', 'true', 1),
            (4, 'courses_report', 'Report_Courses', 'class.report_courses.php', 'true', 1),
            (5, 'aggregate_report', 'Report_Aggregate', 'class.report_aggregate.php', 'true', 1);
CREATE TABLE IF NOT EXISTS `learning_report_filter` (
            `id_filter` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_report` int(10) unsigned NOT NULL DEFAULT '0',
            `author` int(10) unsigned NOT NULL DEFAULT '0',
            `creation_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `filter_name` varchar(255) NOT NULL DEFAULT '',
            `filter_data` text NOT NULL,
            `is_public` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `views` int(5) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_filter`)
            ) ENGINE=InnoDB  DEFAULT CHARSET=utf8;
INSERT INTO `learning_report_filter` (`id_filter`, `id_report`, `author`, `creation_date`, `filter_name`, `filter_data`, `is_public`, `views`) VALUES
        (13, 4, 270, '0000-00-00 00:00:00', 'Courses - Users', 'a:5:{s:9:"id_report";s:1:"4";s:11:"report_name";s:15:"Courses - Users";s:11:"rows_filter";a:2:{s:11:"all_courses";b:1;s:16:"selected_courses";a:0:{}}s:23:"columns_filter_category";s:5:"users";s:14:"columns_filter";a:6:{s:9:"time_belt";a:3:{s:10:"time_range";s:1:"0";s:10:"start_date";s:0:"";s:8:"end_date";s:0:"";}s:21:"org_chart_subdivision";i:0;s:11:"showed_cols";a:7:{i:0;s:12:"_CODE_COURSE";i:1;s:12:"_NAME_COURSE";i:2;s:6:"_INSCR";i:3;s:10:"_MUSTBEGIN";i:4;s:18:"_USER_STATUS_BEGIN";i:5;s:15:"_COMPLETECOURSE";i:6;s:14:"_TOTAL_SESSION";}s:12:"show_percent";b:1;s:9:"all_users";b:1;s:5:"users";a:0:{}}}', 1, 0),
        (25, 2, 270, '0000-00-00 00:00:00', 'Users - Courses', 'a:5:{s:9:"id_report";s:1:"2";s:11:"report_name";s:15:"Users - Courses";s:11:"rows_filter";a:2:{s:5:"users";a:0:{}s:9:"all_users";b:1;}s:23:"columns_filter_category";s:7:"courses";s:14:"columns_filter";a:7:{s:21:"org_chart_subdivision";i:0;s:11:"all_courses";b:1;s:16:"selected_courses";a:0:{}s:11:"sub_filters";a:0:{}s:16:"filter_exclusive";s:1:"1";s:14:"showed_columns";a:12:{i:0;s:8:"_TH_CODE";i:1;s:25:"_TH_USER_INSCRIPTION_DATE";i:2;s:19:"_TH_USER_START_DATE";i:3;s:17:"_TH_USER_END_DATE";i:4;s:20:"_TH_LAST_ACCESS_DATE";i:5;s:15:"_TH_USER_STATUS";i:6;s:20:"_TH_USER_START_SCORE";i:7;s:20:"_TH_USER_FINAL_SCORE";i:8;s:21:"_TH_USER_COURSE_SCORE";i:9;s:23:"_TH_USER_NUMBER_SESSION";i:10;s:21:"_TH_USER_ELAPSED_TIME";i:11;s:18:"_TH_ESTIMATED_TIME";}s:13:"custom_fields";a:0:{}}}', 1, 0),
        (26, 2, 270, '0000-00-00 00:00:00', 'Users - Learning Objects', 'a:5:{s:9:"id_report";s:1:"2";s:11:"report_name";s:24:"Users - Learning Objects";s:11:"rows_filter";a:2:{s:5:"users";a:0:{}s:9:"all_users";b:1;}s:23:"columns_filter_category";s:2:"LO";s:14:"columns_filter";a:6:{s:11:"all_courses";b:1;s:16:"selected_courses";a:0:{}s:8:"lo_types";a:8:{s:3:"faq";s:3:"faq";s:8:"glossary";s:8:"glossary";s:8:"htmlpage";s:8:"htmlpage";s:4:"item";s:4:"item";s:4:"link";s:4:"link";s:4:"poll";s:4:"poll";s:8:"scormorg";s:8:"scormorg";s:4:"test";s:4:"test";}s:13:"lo_milestones";a:0:{}s:14:"showed_columns";a:8:{i:0;s:9:"user_name";i:1;s:11:"course_name";i:2;s:13:"course_status";i:3;s:7:"lo_type";i:4;s:7:"lo_name";i:5;s:12:"firstAttempt";i:6;s:11:"lastAttempt";i:7;s:9:"lo_status";}s:13:"custom_fields";a:0:{}}}', 1, 0),
        (27, 2, 270, '0000-00-00 00:00:00', 'Users - 30 Days Delay', 'a:5:{s:9:"id_report";s:1:"2";s:11:"report_name";s:21:"Users - 30 Days Delay";s:11:"rows_filter";a:2:{s:5:"users";a:0:{}s:9:"all_users";b:1;}s:23:"columns_filter_category";s:5:"delay";s:14:"columns_filter";a:9:{s:21:"report_type_completed";b:1;s:19:"report_type_started";b:1;s:21:"day_from_subscription";s:2:"30";s:20:"day_until_course_end";s:0:"";s:21:"date_until_course_end";s:0:"";s:21:"org_chart_subdivision";i:0;s:11:"all_courses";b:1;s:16:"selected_courses";a:0:{}s:14:"showed_columns";a:7:{i:0;s:9:"_LASTNAME";i:1;s:5:"_NAME";i:2;s:7:"_STATUS";i:3;s:6:"_EMAIL";i:4;s:11:"_DATE_INSCR";i:5;s:18:"_DATE_FIRST_ACCESS";i:6;s:22:"_DATE_COURSE_COMPLETED";}}}', 1, 0);
CREATE TABLE IF NOT EXISTS `learning_report_schedule` (
            `id_report_schedule` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `id_report_filter` int(11) unsigned NOT NULL DEFAULT '0',
            `id_creator` int(11) unsigned NOT NULL DEFAULT '0',
            `name` varchar(255) NOT NULL DEFAULT '',
            `period` varchar(255) NOT NULL DEFAULT '',
            `time` time NOT NULL DEFAULT '00:00:00',
            `creation_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `enabled` tinyint(1) unsigned NOT NULL DEFAULT '1',
            `last_execution` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id_report_schedule`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_report_schedule_recipient` (
            `id_report_schedule` int(11) unsigned NOT NULL DEFAULT '0',
            `id_user` int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_report_schedule`,`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_reservation_category` (
            `idCategory` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `name` varchar(255) NOT NULL DEFAULT '',
            `maxSubscription` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idCategory`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_reservation_events` (
            `idEvent` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `idLaboratory` int(11) NOT NULL DEFAULT '0',
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` longtext,
            `date` date NOT NULL DEFAULT '0000-00-00',
            `maxUser` int(11) NOT NULL DEFAULT '0',
            `deadLine` date NOT NULL DEFAULT '0000-00-00',
            `fromTime` time NOT NULL DEFAULT '00:00:00',
            `toTime` time NOT NULL DEFAULT '00:00:00',
            PRIMARY KEY (`idEvent`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_reservation_perm` (
            `event_id` int(11) NOT NULL DEFAULT '0',
            `user_idst` int(11) NOT NULL DEFAULT '0',
            `perm` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`event_id`,`user_idst`,`perm`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_reservation_subscribed` (
            `idstUser` int(11) NOT NULL DEFAULT '0',
            `idEvent` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idstUser`,`idEvent`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_items` (
            `idscorm_item` int(11) NOT NULL AUTO_INCREMENT,
            `idscorm_organization` int(11) NOT NULL DEFAULT '0',
            `idscorm_parentitem` int(11) DEFAULT NULL,
            `adlcp_prerequisites` varchar(200) DEFAULT NULL,
            `adlcp_maxtimeallowed` varchar(24) DEFAULT NULL,
            `adlcp_timelimitaction` varchar(24) DEFAULT NULL,
            `adlcp_datafromlms` varchar(255) DEFAULT NULL,
            `adlcp_masteryscore` varchar(200) DEFAULT NULL,
            `item_identifier` varchar(255) DEFAULT NULL,
            `identifierref` varchar(255) DEFAULT NULL,
            `idscorm_resource` int(11) DEFAULT NULL,
            `isvisible` set('true','false') DEFAULT 'true',
            `parameters` varchar(100) DEFAULT NULL,
            `title` varchar(100) NOT NULL DEFAULT '',
            `nChild` int(11) NOT NULL DEFAULT '0',
            `nDescendant` int(11) NOT NULL DEFAULT '0',
            `adlcp_completionthreshold` varchar(10) NOT NULL DEFAULT '',
            PRIMARY KEY (`idscorm_item`),
            UNIQUE KEY `idscorm_organization` (`idscorm_organization`,`item_identifier`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_items_track` (
            `idscorm_item_track` int(11) NOT NULL AUTO_INCREMENT,
            `idscorm_organization` int(11) NOT NULL DEFAULT '0',
            `idscorm_item` int(11) DEFAULT NULL,
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idscorm_tracking` int(11) DEFAULT NULL,
            `status` varchar(16) NOT NULL DEFAULT 'not attempted',
            `nChild` int(11) NOT NULL DEFAULT '0',
            `nChildCompleted` int(11) NOT NULL DEFAULT '0',
            `nDescendant` int(11) NOT NULL DEFAULT '0',
            `nDescendantCompleted` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idscorm_item_track`),
            KEY `idscorm_organization` (`idscorm_organization`),
            KEY `idscorm_item` (`idscorm_item`),
            KEY `idUser` (`idUser`),
            KEY `idscorm_tracking` (`idscorm_tracking`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COMMENT='Join table 3 factor';
CREATE TABLE IF NOT EXISTS `learning_scorm_organizations` (
            `idscorm_organization` int(11) NOT NULL AUTO_INCREMENT,
            `org_identifier` varchar(255) NOT NULL DEFAULT '',
            `idscorm_package` int(11) NOT NULL DEFAULT '0',
            `title` varchar(100) DEFAULT NULL,
            `nChild` int(11) NOT NULL DEFAULT '0',
            `nDescendant` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idscorm_organization`),
            UNIQUE KEY `idsco_package_unique` (`org_identifier`,`idscorm_package`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_package` (
            `idscorm_package` int(11) NOT NULL AUTO_INCREMENT,
            `idpackage` varchar(255) NOT NULL DEFAULT '',
            `idProg` int(11) NOT NULL DEFAULT '0',
            `path` varchar(255) NOT NULL DEFAULT '',
            `defaultOrg` varchar(255) NOT NULL DEFAULT '',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `scormVersion` varchar(10) NOT NULL DEFAULT '1.2',
            PRIMARY KEY (`idscorm_package`),
            KEY `idUser` (`idUser`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_resources` (
            `idscorm_resource` int(11) NOT NULL AUTO_INCREMENT,
            `idsco` varchar(255) NOT NULL DEFAULT '',
            `idscorm_package` int(11) NOT NULL DEFAULT '0',
            `scormtype` set('sco','asset') DEFAULT NULL,
            `href` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`idscorm_resource`),
            UNIQUE KEY `idsco_package_unique` (`idsco`,`idscorm_package`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_tracking` (
            `idscorm_tracking` int(11) NOT NULL AUTO_INCREMENT,
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idscorm_item` int(11) NOT NULL DEFAULT '0',
            `user_name` varchar(255) DEFAULT NULL,
            `lesson_location` varchar(255) DEFAULT NULL,
            `credit` varchar(24) DEFAULT NULL,
            `lesson_status` varchar(24) DEFAULT NULL,
            `entry` varchar(24) DEFAULT NULL,
            `score_raw` float DEFAULT NULL,
            `score_max` float DEFAULT NULL,
            `score_min` float DEFAULT NULL,
            `total_time` varchar(15) DEFAULT '0000:00:00.00',
            `lesson_mode` varchar(24) DEFAULT NULL,
            `exit` varchar(24) DEFAULT NULL,
            `session_time` varchar(15) DEFAULT NULL,
            `suspend_data` blob,
            `launch_data` blob,
            `comments` blob,
            `comments_from_lms` blob,
            `xmldata` longblob,
            `first_access` datetime DEFAULT NULL,
            `last_access` datetime DEFAULT NULL,
            PRIMARY KEY (`idscorm_tracking`),
            UNIQUE KEY `Unique_tracking_usersco` (`idUser`,`idReference`,`idscorm_item`),
            KEY `idUser` (`idUser`),
            KEY `idscorm_resource` (`idReference`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_scorm_tracking_history` (
            `idscorm_tracking` int(11) NOT NULL DEFAULT '0',
            `date_action` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `score_raw` float DEFAULT NULL,
            `score_max` float DEFAULT NULL,
            `session_time` varchar(15) DEFAULT NULL,
            `lesson_status` varchar(24) NOT NULL DEFAULT '',
            PRIMARY KEY (`idscorm_tracking`,`date_action`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_statuschangelog` (
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `status_user` tinyint(1) NOT NULL DEFAULT '0',
            `when_do` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY (`idUser`,`idCourse`,`when_do`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_sysforum` (
            `idMessage` int(11) NOT NULL AUTO_INCREMENT,
            `key1` varchar(255) NOT NULL DEFAULT '',
            `key2` int(11) NOT NULL DEFAULT '0',
            `key3` int(11) DEFAULT NULL,
            `title` varchar(255) NOT NULL DEFAULT '',
            `textof` text NOT NULL,
            `posted` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `author` int(11) NOT NULL DEFAULT '0',
            `attach` varchar(255) NOT NULL DEFAULT '',
            `locked` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idMessage`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_teacher_profile` (
            `id_user` int(11) NOT NULL DEFAULT '0',
            `curriculum` text NOT NULL,
            `publications` text NOT NULL,
            PRIMARY KEY (`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_test` (
            `idTest` int(11) NOT NULL AUTO_INCREMENT,
            `author` int(11) NOT NULL DEFAULT '0',
            `title` varchar(255) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `point_type` tinyint(1) NOT NULL DEFAULT '0',
            `point_required` double NOT NULL DEFAULT '0',
            `display_type` tinyint(1) NOT NULL DEFAULT '0',
            `order_type` tinyint(1) NOT NULL DEFAULT '0',
            `shuffle_answer` tinyint(1) NOT NULL DEFAULT '0',
            `question_random_number` int(4) NOT NULL DEFAULT '0',
            `save_keep` tinyint(1) NOT NULL DEFAULT '0',
            `mod_doanswer` tinyint(1) NOT NULL DEFAULT '1',
            `can_travel` tinyint(1) NOT NULL DEFAULT '1',
            `show_only_status` tinyint(1) NOT NULL DEFAULT '0',
            `show_score` tinyint(1) NOT NULL DEFAULT '1',
            `show_score_cat` tinyint(1) NOT NULL DEFAULT '0',
            `show_doanswer` tinyint(1) NOT NULL DEFAULT '0',
            `show_solution` tinyint(1) NOT NULL DEFAULT '0',
            `time_dependent` tinyint(1) NOT NULL DEFAULT '0',
            `time_assigned` int(6) NOT NULL DEFAULT '0',
            `penality_test` tinyint(1) NOT NULL DEFAULT '0',
            `penality_time_test` double NOT NULL DEFAULT '0',
            `penality_quest` tinyint(1) NOT NULL DEFAULT '0',
            `penality_time_quest` double NOT NULL DEFAULT '0',
            `max_attempt` int(11) NOT NULL DEFAULT '0',
            `hide_info` tinyint(1) NOT NULL DEFAULT '0',
            `order_info` text NOT NULL,
            `cf_info` text NOT NULL,
            `use_suspension` tinyint(3) unsigned NOT NULL DEFAULT '0',
            `suspension_num_attempts` int(10) unsigned NOT NULL DEFAULT '0',
            `suspension_num_hours` int(10) unsigned NOT NULL DEFAULT '0',
            `suspension_prerequisites` tinyint(3) unsigned NOT NULL DEFAULT '0',
            `chart_options` text NOT NULL,
            `mandatory_answer` tinyint(1) unsigned NOT NULL DEFAULT '0',
            `score_max` int(11) NOT NULL DEFAULT '0',
            `obj_type` varchar(45) DEFAULT 'test',
            `retain_answers_history` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idTest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testquest` (
            `idQuest` int(11) NOT NULL AUTO_INCREMENT,
            `idTest` int(11) NOT NULL DEFAULT '0',
            `idCategory` int(11) NOT NULL DEFAULT '0',
            `type_quest` varchar(255) NOT NULL DEFAULT '',
            `title_quest` text NOT NULL,
            `difficult` int(1) NOT NULL DEFAULT '3',
            `time_assigned` int(5) NOT NULL DEFAULT '0',
            `sequence` int(5) NOT NULL DEFAULT '0',
            `page` int(11) NOT NULL DEFAULT '0',
            `shuffle` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idQuest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testquestanswer` (
            `idAnswer` int(11) NOT NULL AUTO_INCREMENT,
            `idQuest` int(11) NOT NULL DEFAULT '0',
            `sequence` int(11) NOT NULL DEFAULT '0',
            `is_correct` int(11) NOT NULL DEFAULT '0',
            `answer` text NOT NULL,
            `comment` text NOT NULL,
            `score_correct` double NOT NULL DEFAULT '0',
            `score_incorrect` double NOT NULL DEFAULT '0',
            PRIMARY KEY (`idAnswer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testquestanswer_associate` (
            `idAnswer` int(11) NOT NULL AUTO_INCREMENT,
            `idQuest` int(11) NOT NULL DEFAULT '0',
            `answer` text NOT NULL,
            PRIMARY KEY (`idAnswer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testquest_extra` (
            `idQuest` int(11) NOT NULL DEFAULT '0',
            `idAnswer` int(11) NOT NULL DEFAULT '0',
            `extra_info` text NOT NULL,
            PRIMARY KEY (`idQuest`,`idAnswer`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testtrack` (
            `idTrack` int(11) NOT NULL AUTO_INCREMENT,
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idTest` int(11) NOT NULL DEFAULT '0',
            `date_attempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_attempt_mod` datetime DEFAULT NULL,
            `date_end_attempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `last_page_seen` int(11) NOT NULL DEFAULT '0',
            `last_page_saved` int(11) NOT NULL DEFAULT '0',
            `number_of_save` int(11) NOT NULL DEFAULT '0',
            `number_of_attempt` int(11) NOT NULL DEFAULT '0',
            `score` double DEFAULT NULL,
            `bonus_score` double NOT NULL DEFAULT '0',
            `score_status` enum('valid','not_checked','not_passed','passed','not_complete','doing') NOT NULL DEFAULT 'not_complete',
            `comment` text NOT NULL,
            `attempts_for_suspension` int(10) unsigned NOT NULL DEFAULT '0',
            `suspended_until` datetime DEFAULT NULL,
            PRIMARY KEY (`idTrack`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testtrack_answer` (
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `idQuest` int(11) NOT NULL DEFAULT '0',
            `idAnswer` int(11) NOT NULL DEFAULT '0',
            `score_assigned` double NOT NULL DEFAULT '0',
            `more_info` longtext NOT NULL,
            `manual_assigned` tinyint(1) NOT NULL DEFAULT '0',
            `user_answer` tinyint(1) unsigned DEFAULT '0',
            `number_time` tinyint(4) NOT NULL DEFAULT '1',
            PRIMARY KEY (`idTrack`,`idQuest`,`idAnswer`,`number_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testtrack_page` (
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `page` int(3) NOT NULL DEFAULT '0',
            `display_from` datetime DEFAULT NULL,
            `display_to` datetime DEFAULT NULL,
            `accumulated` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idTrack`,`page`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testtrack_quest` (
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `idQuest` int(11) NOT NULL DEFAULT '0',
            `page` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idTrack`,`idQuest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_testtrack_times` (
            `idTrack` int(11) NOT NULL DEFAULT '0',
            `idReference` int(11) NOT NULL DEFAULT '0',
            `idTest` int(11) NOT NULL DEFAULT '0',
            `date_attempt` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `number_time` tinyint(4) NOT NULL DEFAULT '0',
            `score` double NOT NULL DEFAULT '0',
            `score_status` varchar(50) NOT NULL DEFAULT '',
            `date_begin` DATETIME NOT NULL ,
            `date_end` DATETIME NOT NULL ,
            `time` INT( 11 ) NOT NULL ,
            PRIMARY KEY (`idTrack`,`number_time`,`idTest`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_time_period` (
            `id_period` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `title` varchar(255) NOT NULL DEFAULT '',
            `label` varchar(255) NOT NULL DEFAULT '',
            `start_date` date NOT NULL DEFAULT '0000-00-00',
            `end_date` date NOT NULL DEFAULT '0000-00-00',
            PRIMARY KEY (`id_period`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_trackingeneral` (
            `idTrack` int(11) NOT NULL AUTO_INCREMENT,
            `idEnter` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `session_id` varchar(255) NOT NULL DEFAULT '',
            `function` varchar(250) NOT NULL DEFAULT '',
            `type` varchar(255) NOT NULL DEFAULT '',
            `timeof` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `ip` varchar(30) NOT NULL DEFAULT '',
            PRIMARY KEY (`idTrack`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_tracksession` (
            `idEnter` int(11) NOT NULL AUTO_INCREMENT,
            `idCourse` int(11) NOT NULL DEFAULT '0',
            `idUser` int(11) NOT NULL DEFAULT '0',
            `session_id` varchar(255) NOT NULL DEFAULT '',
            `enterTime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `numOp` int(5) NOT NULL DEFAULT '0',
            `lastFunction` varchar(50) NOT NULL DEFAULT '',
            `lastOp` varchar(5) NOT NULL DEFAULT '',
            `lastTime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `ip_address` varchar(40) NOT NULL DEFAULT '',
            `active` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idEnter`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_transaction` (
            `id_transaction` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL DEFAULT '0',
            `date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `date_confirm` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            `price` int(11) NOT NULL DEFAULT '0',
            `payment_status` tinyint(1) NOT NULL DEFAULT '0',
            `course_status` tinyint(1) NOT NULL DEFAULT '0',
            `method` varchar(255) NULL DEFAULT '',
            `payment_note` text NOT NULL,
            `course_note` text NOT NULL,
            PRIMARY KEY (`id_transaction`),
            KEY `id_user` (`id_user`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_transaction_info` (
            `id_transaction` int(11) NOT NULL DEFAULT '0',
            `id_course` int(11) NOT NULL DEFAULT '0',
            `id_date` int(11) NOT NULL DEFAULT '0',
            PRIMARY KEY (`id_transaction`,`id_course`,`id_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_webpages` (
            `idPages` int(11) NOT NULL AUTO_INCREMENT,
            `title` varchar(200) NOT NULL DEFAULT '',
            `description` text NOT NULL,
            `language` varchar(255) NOT NULL DEFAULT '',
            `sequence` int(5) NOT NULL DEFAULT '0',
            `publish` tinyint(1) NOT NULL DEFAULT '0',
            `in_home` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`idPages`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `learning_wiki_course` (
            `course_id` int(11) NOT NULL DEFAULT '0',
            `wiki_id` int(11) NOT NULL DEFAULT '0',
            `is_owner` tinyint(1) NOT NULL DEFAULT '0',
            PRIMARY KEY (`course_id`,`wiki_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
UPDATE `learning_module`
                        SET `mvc_path` = 'lms/course/infocourse'
                        WHERE `learning_module`.`module_name` = 'course'
                        AND `learning_module`.`default_op` = 'infocourse';
ALTER TABLE `core_lang_text`
                            MODIFY COLUMN `text_key` varchar(255) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT '' AFTER `id_text`;
CREATE TABLE IF NOT EXISTS `dashboard_layouts`
            (
                `id` bigint(20) NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `caption` varchar(255) NOT NULL,
                `status` varchar(255) NOT NULL,
                `default` tinyint(1) NOT NULL DEFAULT 0,
                `created_at` timestamp DEFAULT '0000-00-00 00:00:00',
                `updated_at` timestamp NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE INDEX `name_idx`(`name`) USING BTREE,
                INDEX `status_idx`(`status`) USING BTREE
            ) ENGINE = InnoDB
            DEFAULT CHARSET = utf8;
CREATE TABLE IF NOT EXISTS `dashboard_block_config`
            (
                `id`           bigint(20)   NOT NULL AUTO_INCREMENT,
                `block_class`  varchar(255) NOT NULL,
                `block_config` text         NOT NULL,
                `position`     bigint(20)   NOT NULL DEFAULT '999',
                `dashboard_id` bigint(20) NOT NULL,
                `created_at` datetime DEFAULT '0000-00-00 00:00:00',
                `updated_at` timestamp NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `block_class_idx` (`block_class`)
            ) ENGINE = InnoDB
            DEFAULT CHARSET = utf8;
CREATE TABLE IF NOT EXISTS `dashboard_blocks`
            (
                `id`          bigint(20)   NOT NULL AUTO_INCREMENT,
                `block_class` varchar(255) NOT NULL,
                `created_at` datetime DEFAULT '0000-00-00 00:00:00',
                `updated_at` timestamp NULL ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `block_class_unique` (`block_class`)
            ) ENGINE = InnoDB
            DEFAULT CHARSET = utf8;
CREATE TABLE IF NOT EXISTS  `dashboard_permission` 
            (
            `id_dashboard` int(11) NOT NULL,
            `idst_list` text NOT NULL,
            PRIMARY KEY (`id_dashboard`)
            ) ENGINE=InnoDB 
            DEFAULT CHARSET=utf8;
INSERT IGNORE INTO `dashboard_blocks` (`id`, `block_class`, `created_at`)
            VALUES (1, 'DashboardBlockCalendarLms', CURRENT_TIMESTAMP),
                (2, 'DashboardBlockCertificatesLms',CURRENT_TIMESTAMP),
                (3, 'DashboardBlockAnnouncementsLms',CURRENT_TIMESTAMP),
                (4, 'DashboardBlockCoursesLms',CURRENT_TIMESTAMP),
                (5, 'DashboardBlockMessagesLms',CURRENT_TIMESTAMP),
                (6, 'DashboardBlockWelcomeLms',CURRENT_TIMESTAMP),
                (7, 'DashboardBlockBannerLms',CURRENT_TIMESTAMP),
                (8, 'DashboardBlockCommunicationLms',CURRENT_TIMESTAMP),
                (9, 'DashboardBlockNewsLms',CURRENT_TIMESTAMP),
                (10, 'DashboardBlockCourseAttendanceGraphLms',CURRENT_TIMESTAMP);
INSERT IGNORE INTO learning_middlearea (`obj_index`, `disabled`, `idst_list`, `sequence`)
            VALUES ('tb_dashboard', '1', 'a:0:{}', '0');
INSERT IGNORE INTO core_lang_text (text_key, text_module, text_attributes)
            VALUES ('_DASHBOARD', 'middlearea', '');
INSERT IGNORE INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            VALUES ((SELECT id_text FROM core_lang_text where text_key = '_DASHBOARD' and text_module = 'middlearea'),
                'english', 'Dashboard', NOW());
INSERT IGNORE INTO core_lang_translation (id_text, lang_code, translation_text, save_date)
            VALUES ((SELECT id_text FROM core_lang_text where text_key = '_DASHBOARD' and text_module = 'middlearea'),
                'italian', 'Dashboard', NOW());
INSERT IGNORE INTO `learning_module`
            VALUES (47, 'dashboard', 'show', '_DASHBOARD', 'view', '', '', 'all', 'lms/dashboard/show');
SET @max = (SELECT MAX(idMenu) + 1 FROM `core_menu`); 
                    INSERT IGNORE INTO `core_menu`(`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`)
                        VALUES (@max, '_DASHBOARD', '', 4, 'true', 'true', NULL, NULL, 'lms');
                    INSERT IGNORE INTO `core_menu_under`(`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`,`of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`)
                        VALUES (@max, @max, 'course', '_DASHBOARD', NULL, 'view', 'lms', 4, NULL, NULL, 'lms/dashboard/show');
                    SET @max = (SELECT MAX(idMenu) + 1 FROM `core_menu`);
                    INSERT IGNORE INTO `core_menu`(`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`)
                        VALUES (@max, '_DASHBOARD_CONFIGURATION', '', 4, 'true', 'true', '5', NULL, 'framework');
                    INSERT IGNORE INTO `core_menu_under`(`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`,`of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`)
                        VALUES (@max, @max, 'dashboardsettings', '_DASHBOARD_CONFIGURATION', '', 'view', 'framework', 1, '', '','adm/dashboardsettings/show');
                    ;
ALTER TABLE `learning_course` CHANGE `credits` `credits` double NOT NULL DEFAULT 0;
ALTER TABLE `dashboard_block_config`
        ADD CONSTRAINT `config_layout_fk` FOREIGN KEY (`dashboard_id`) REFERENCES `dashboard_layouts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

-- Version Formalms\Migrations\Version20220815000003
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
CREATE TABLE IF NOT EXISTS `conference_booking` (
          `booking_id` int(11) NOT NULL AUTO_INCREMENT,
          `room_id` int(11) NOT NULL DEFAULT '0',
          `platform` varchar(255) NOT NULL DEFAULT '',
          `module` varchar(100) NOT NULL DEFAULT '',
          `user_idst` int(11) NOT NULL DEFAULT '0',
          `approved` tinyint(1) NOT NULL DEFAULT '0',
          PRIMARY KEY (`booking_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
CREATE TABLE IF NOT EXISTS `conference_dimdim` (
          `id` bigint(20) NOT NULL AUTO_INCREMENT,
          `idConference` bigint(20) NOT NULL DEFAULT '0',
          `confkey` varchar(255) DEFAULT NULL,
          `emailuser` varchar(255) DEFAULT NULL,
          `displayname` varchar(255) DEFAULT NULL,
          `timezone` varchar(255) DEFAULT NULL,
          `audiovideosettings` int(11) DEFAULT NULL,
          `maxmikes` int(11) DEFAULT NULL,
          `schedule_info` text NOT NULL,
          `extra_conf` text NOT NULL,
          PRIMARY KEY (`id`),
          KEY `idConference` (`idConference`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
CREATE TABLE IF NOT EXISTS `conference_menu` (
          `idMenu` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(255) NOT NULL DEFAULT '',
          `image` varchar(255) NOT NULL DEFAULT '',
          `sequence` int(3) NOT NULL DEFAULT '0',
          `collapse` enum('true','false') NOT NULL DEFAULT 'false',
          PRIMARY KEY (`idMenu`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 AUTO_INCREMENT=2;
INSERT INTO `conference_menu` (`idMenu`, `name`, `image`, `sequence`, `collapse`) VALUES
            (1, '_MAIN_CONFERENCE_MANAGMENT', '', 1, 'true');
CREATE TABLE IF NOT EXISTS `conference_menu_under` (
          `idUnder` int(11) NOT NULL AUTO_INCREMENT,
          `idMenu` int(11) NOT NULL DEFAULT '0',
          `module_name` varchar(255) NOT NULL DEFAULT '',
          `default_name` varchar(255) NOT NULL DEFAULT '',
          `default_op` varchar(255) NOT NULL DEFAULT '',
          `associated_token` varchar(255) NOT NULL DEFAULT '',
          `of_platform` varchar(255) DEFAULT NULL,
          `sequence` int(3) NOT NULL DEFAULT '0',
          `class_file` varchar(255) NOT NULL DEFAULT '',
          `class_name` varchar(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`idUnder`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 AUTO_INCREMENT=3;
INSERT INTO `conference_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`) VALUES
            (2, 1, 'room', '_ROOM', 'room', 'view', NULL, 2, 'class.room.php', 'Module_Room');
CREATE TABLE IF NOT EXISTS `conference_room` (
          `id` bigint(20) NOT NULL AUTO_INCREMENT,
          `idCal` bigint(20) NOT NULL DEFAULT '0',
          `idCourse` bigint(20) NOT NULL DEFAULT '0',
          `idSt` bigint(20) NOT NULL DEFAULT '0',
          `name` varchar(255) DEFAULT NULL,
          `room_type` varchar(255) DEFAULT NULL,
          `starttime` bigint(20) DEFAULT NULL,
          `endtime` bigint(20) DEFAULT NULL,
          `meetinghours` int(11) DEFAULT NULL,
          `maxparticipants` int(11) DEFAULT NULL,
          `bookable` tinyint(1) unsigned NOT NULL DEFAULT '0',
          PRIMARY KEY (`id`),
          KEY `idCourse` (`idCourse`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
CREATE TABLE IF NOT EXISTS `conference_rules_admin` (
          `server_status` enum('yes','no') NOT NULL DEFAULT 'yes',
          `enable_recording_function` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_advice_insert` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_chat_recording` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_private_subroom` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_public_subroom` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_drawboard_watch` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_drawboard_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_audio` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_webcam` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_stream_watch` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_strem_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_remote_desktop` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          PRIMARY KEY (`server_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `conference_rules_room` (
          `id_room` int(11) NOT NULL AUTO_INCREMENT,
          `enable_recording_function` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_advice_insert` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_chat_recording` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_private_subroom` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_public_subroom` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_drawboard_watch` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_drawboard_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_audio` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_webcam` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_stream_watch` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_strem_write` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `enable_remote_desktop` enum('admin','alluser','noone') NOT NULL DEFAULT 'noone',
          `room_name` varchar(255) NOT NULL DEFAULT '',
          `room_type` enum('course','private','public') NOT NULL DEFAULT 'course',
          `id_source` int(11) NOT NULL DEFAULT '0',
          `room_parent` int(11) NOT NULL DEFAULT '0',
          `advice_one` text,
          `advice_two` text,
          `advice_three` text,
          `room_logo` varchar(255) DEFAULT NULL,
          `room_sponsor` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id_room`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;
CREATE TABLE IF NOT EXISTS `conference_rules_root` (
          `system_type` enum('p2p','server') NOT NULL DEFAULT 'p2p',
          `server_ip` varchar(255) DEFAULT NULL,
          `server_port` int(5) unsigned DEFAULT NULL,
          `server_path` varchar(255) DEFAULT NULL,
          `max_user_at_time` int(11) unsigned NOT NULL DEFAULT '0',
          `max_room_at_time` int(11) unsigned NOT NULL DEFAULT '0',
          `max_subroom_for_room` int(11) unsigned NOT NULL DEFAULT '0',
          `enable_drawboard` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_livestream` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_remote_desktop` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_webcam` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_audio` enum('yes','no') NOT NULL DEFAULT 'no',
          PRIMARY KEY (`system_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS `conference_rules_user` (
          `id_user` int(11) NOT NULL AUTO_INCREMENT,
          `last_hit` int(11) NOT NULL DEFAULT '0',
          `id_room` int(11) NOT NULL DEFAULT '0',
          `userid` varchar(255) NOT NULL DEFAULT '',
          `user_ip` varchar(15) NOT NULL DEFAULT '',
          `first_name` varchar(255) NOT NULL DEFAULT '',
          `last_name` varchar(255) NOT NULL DEFAULT '',
          `level` int(11) NOT NULL DEFAULT '0',
          `auto_reload` tinyint(1) NOT NULL DEFAULT '0',
          `banned_until` datetime DEFAULT NULL,
          `chat_record` enum('yes','no') NOT NULL DEFAULT 'no',
          `advice_insert` enum('yes','no') NOT NULL DEFAULT 'no',
          `write_in_chat` enum('yes','no') NOT NULL DEFAULT 'no',
          `request_to_chat` enum('yes','no') NOT NULL DEFAULT 'no',
          `create_public_subroom` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_webcam` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_audio` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_drawboard_watch` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_drawboard_draw` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_livestream_watch` enum('yes','no') NOT NULL DEFAULT 'no',
          `enable_livestream_publish` enum('yes','no') NOT NULL DEFAULT 'no',
          `accept_private_message` enum('yes','no') NOT NULL DEFAULT 'no',
          `picture` varchar(255) DEFAULT NULL,
          PRIMARY KEY (`id_user`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;

-- Version Formalms\Migrations\Version20221012000004
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
DROP TABLE IF EXISTS `learning_certiticate_meta`;
DROP TABLE IF EXISTS `learning_certiticate_meta_assign`;
DROP TABLE IF EXISTS `learning_certiticate_meta_course`;
DROP TABLE IF EXISTS `conference_teleskill`;
DROP TABLE IF EXISTS `conference_teleskill_log`;
DROP TABLE IF EXISTS `conference_teleskill_room`;
DROP TABLE IF EXISTS `conference_chat_msg`;
DROP TABLE IF EXISTS `conference_chatperm`;
DROP TABLE IF EXISTS `conference_dimdim`;
SET @dbname = DATABASE();
        SET @index = "core_lang_translation_ibfk_1";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS 
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE `core_lang_translation`
                DROP FOREIGN KEY `core_lang_translation_ibfk_1`",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;;
SET @dbname = DATABASE();
        SET @index = "core_lang_translation_ibfk_2";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS 
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE `core_lang_translation`
                DROP FOREIGN KEY `core_lang_translation_ibfk_2`",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;;
SET @dbname = DATABASE();
        SET @index = "core_role_ibfk_1";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS 
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE `core_role`
                DROP FOREIGN KEY `core_role_ibfk_1`",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;;
SET @dbname = DATABASE();
        SET @index = "core_role_members_ibfk_1";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS 
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE `core_role_members`
                DROP FOREIGN KEY `core_role_members_ibfk_1`",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;;
SET @dbname = DATABASE();
        SET @index = "config_layout_fk";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.TABLE_CONSTRAINTS 
          WHERE table_schema = @dbname AND CONSTRAINT_TYPE = "FOREIGN KEY"
            AND constraint_name = @index
          ) > 0,
          "ALTER TABLE `dashboard_block_config`
                DROP FOREIGN KEY `config_layout_fk`",
          "SELECT 1"
            )
        );
        PREPARE dropForeignKeyIfExists FROM @preparedStatement;
        EXECUTE dropForeignKeyIfExists;
        DEALLOCATE PREPARE dropForeignKeyIfExists;;
DROP PROCEDURE
                IF
                EXISTS `drop_index_if_exists`;
        CREATE PROCEDURE drop_index_if_exists ( IN theIndexName VARCHAR ( 128 ), IN theTable VARCHAR ( 128 ) ) 
            BEGIN
                DECLARE existing INT;
        SELECT
            COUNT(*) INTO existing 
        FROM
            information_schema.statistics 
        WHERE
            TABLE_SCHEMA = DATABASE () 
            AND table_name = theTable 
            AND index_name = theIndexName;
            
            IF existing > 0 THEN
                
                SET @s = CONCAT( "DROP INDEX `", theIndexName, "` ON `", theTable, "`" );
                PREPARE stmt FROM @s;
                EXECUTE stmt;
            
            END IF;
        
        END;;
CALL drop_index_if_exists ( "class", "core_event_class");
CALL drop_index_if_exists ( "id_common", "core_field");
CALL drop_index_if_exists ( "idstMember", "core_group_members");
CALL drop_index_if_exists ( "lang_code", "core_lang_translation");
CALL drop_index_if_exists ( "roleid", "core_role");
CALL drop_index_if_exists ( "google_id_2", "core_user");
CALL drop_index_if_exists ( "twitter_id_2", "core_user");
CALL drop_index_if_exists ( "linkedin_id_2", "core_user");
CALL drop_index_if_exists ( "facebook_id_2", "core_user");
CALL drop_index_if_exists ( "id_course", "learning_certificate_assign");
CALL drop_index_if_exists ( "id_user", "learning_certificate_assign");
CALL drop_index_if_exists ( "idcourse", "learning_courseuser");
CALL drop_index_if_exists ( "courseuser_course_idx", "learning_courseuser");
CALL drop_index_if_exists ( "iduser", "learning_courseuser");
CALL drop_index_if_exists ( "iduser", "learning_courseuser");
CALL drop_index_if_exists ( "kind", "learning_organization_access");
CALL drop_index_if_exists ( "idObject", "learning_organization_access");
CALL drop_index_if_exists ( "PRIMARY", "core_customfield_area");
CALL drop_index_if_exists ( "PRIMARY", "core_customfield_lang");
CALL drop_index_if_exists ( "PRIMARY", "core_customfield_son_lang");
CALL drop_index_if_exists ( "PRIMARY", "core_privacypolicy_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_communication_lang");
CALL drop_index_if_exists ( "PRIMARY", "learning_kb_tree_info");
CALL drop_index_if_exists ( "PRIMARY", "learning_wiki_course");
CALL drop_index_if_exists ( "PRIMARY", "learning_transaction_info");
CALL drop_index_if_exists ( "PRIMARY", "learning_testtrack_times");
CALL drop_index_if_exists ( "PRIMARY", "learning_testtrack_quest");
CALL drop_index_if_exists ( "PRIMARY", "core_org_chart_fieldentry");
CALL drop_index_if_exists ( "PRIMARY", "core_org_chart_field");
CALL drop_index_if_exists ( "PRIMARY", "core_org_chart");
CALL drop_index_if_exists ( "PRIMARY", "core_newsletter_sendto");
CALL drop_index_if_exists ( "PRIMARY", "core_message_user");
CALL drop_index_if_exists ( "PRIMARY", "core_lang_translation");
CALL drop_index_if_exists ( "PRIMARY", "core_lang_language");
CALL drop_index_if_exists ( "PRIMARY", "core_hteditor");
CALL drop_index_if_exists ( "PRIMARY", "core_group_user_waiting");
CALL drop_index_if_exists ( "PRIMARY", "core_group_members");
CALL drop_index_if_exists ( "PRIMARY", "core_group_fields");
CALL drop_index_if_exists ( "PRIMARY", "core_group");
CALL drop_index_if_exists ( "PRIMARY", "core_fncrole_lang");
CALL drop_index_if_exists ( "PRIMARY", "core_fncrole_group_lang");
CALL drop_index_if_exists ( "PRIMARY", "core_fncrole_competence");
CALL drop_index_if_exists ( "PRIMARY", "core_fncrole");
CALL drop_index_if_exists ( "PRIMARY", "core_field_userentry");
CALL drop_index_if_exists ( "PRIMARY", "core_field_type");
CALL drop_index_if_exists ( "PRIMARY", "core_event_user");
CALL drop_index_if_exists ( "PRIMARY", "core_event_property");
CALL drop_index_if_exists ( "PRIMARY", "core_event_consumer_class");
CALL drop_index_if_exists ( "PRIMARY", "core_customfield_type");
CALL drop_index_if_exists ( "PRIMARY", "core_customfield_entry");
CALL drop_index_if_exists ( "PRIMARY", "core_connector");
CALL drop_index_if_exists ( "PRIMARY", "core_connection");
CALL drop_index_if_exists ( "PRIMARY", "core_code_org");
CALL drop_index_if_exists ( "PRIMARY", "core_code_course");
CALL drop_index_if_exists ( "PRIMARY", "core_code_association");
CALL drop_index_if_exists ( "PRIMARY", "core_code");
CALL drop_index_if_exists ( "PRIMARY", "core_admin_tree");
CALL drop_index_if_exists ( "PRIMARY", "core_admin_course");
CALL drop_index_if_exists ( "PRIMARY", "conference_rules_root");
CALL drop_index_if_exists ( "PRIMARY", "conference_rules_admin");
CALL drop_index_if_exists ( "PRIMARY", "learning_certificate_assign");
CALL drop_index_if_exists ( "PRIMARY", "learning_catalogue_member");
CALL drop_index_if_exists ( "PRIMARY", "learning_catalogue_entry");
CALL drop_index_if_exists ( "PRIMARY", "learning_calendar");
CALL drop_index_if_exists ( "PRIMARY", "learning_assessment_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_aggregated_cert_assign");
CALL drop_index_if_exists ( "PRIMARY", "learning_adviceuser");
CALL drop_index_if_exists ( "PRIMARY", "dashboard_permission");
CALL drop_index_if_exists ( "PRIMARY", "core_wiki_revision");
CALL drop_index_if_exists ( "PRIMARY", "core_wiki_page_info");
CALL drop_index_if_exists ( "PRIMARY", "core_user_temp");
CALL drop_index_if_exists ( "PRIMARY", "core_user_profileview");
CALL drop_index_if_exists ( "PRIMARY", "core_transaction_info");
CALL drop_index_if_exists ( "PRIMARY", "core_tag_resource");
CALL drop_index_if_exists ( "PRIMARY", "core_tag_relation");
CALL drop_index_if_exists ( "PRIMARY", "core_setting_user");
CALL drop_index_if_exists ( "PRIMARY", "core_setting_list");
CALL drop_index_if_exists ( "PRIMARY", "core_setting_group");
CALL drop_index_if_exists ( "PRIMARY", "core_setting");
CALL drop_index_if_exists ( "PRIMARY", "core_rules_entity");
CALL drop_index_if_exists ( "PRIMARY", "core_role_members");
CALL drop_index_if_exists ( "PRIMARY", "core_role");
CALL drop_index_if_exists ( "PRIMARY", "core_revision");
CALL drop_index_if_exists ( "PRIMARY", "core_rest_authentication");
CALL drop_index_if_exists ( "PRIMARY", "core_reg_setting");
CALL drop_index_if_exists ( "PRIMARY", "core_reg_list");
CALL drop_index_if_exists ( "PRIMARY", "core_pwd_recover");
CALL drop_index_if_exists ( "PRIMARY", "core_privacypolicy_lang");
CALL drop_index_if_exists ( "PRIMARY", "core_platform");
CALL drop_index_if_exists ( "PRIMARY", "core_password_history");
CALL drop_index_if_exists ( "PRIMARY", "learning_certificate_course");
CALL drop_index_if_exists ( "PRIMARY", "learning_certificate_tags");
CALL drop_index_if_exists ( "PRIMARY", "learning_commontrack");
CALL drop_index_if_exists ( "PRIMARY", "learning_communication_category_lang");
CALL drop_index_if_exists ( "PRIMARY", "learning_communication_track");
CALL drop_index_if_exists ( "PRIMARY", "learning_competence_category_lang");
CALL drop_index_if_exists ( "PRIMARY", "learning_competence_course");
CALL drop_index_if_exists ( "PRIMARY", "learning_competence_lang");
CALL drop_index_if_exists ( "PRIMARY", "learning_competence_required");
CALL drop_index_if_exists ( "PRIMARY", "learning_competence_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_course_date_presence");
CALL drop_index_if_exists ( "PRIMARY", "learning_course_date_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_course_editions_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_coursepath_courses");
CALL drop_index_if_exists ( "PRIMARY", "learning_coursepath_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_coursereport_score");
CALL drop_index_if_exists ( "PRIMARY", "learning_courseuser");
CALL drop_index_if_exists ( "PRIMARY", "learning_forum_access");
CALL drop_index_if_exists ( "PRIMARY", "learning_forum_notifier");
CALL drop_index_if_exists ( "PRIMARY", "learning_forum_timing");
CALL drop_index_if_exists ( "PRIMARY", "learning_games_access");
CALL drop_index_if_exists ( "PRIMARY", "learning_games_track");
CALL drop_index_if_exists ( "PRIMARY", "learning_htmlfront");
CALL drop_index_if_exists ( "PRIMARY", "learning_kb_rel");
CALL drop_index_if_exists ( "PRIMARY", "learning_label");
CALL drop_index_if_exists ( "PRIMARY", "learning_label_course");
CALL drop_index_if_exists ( "PRIMARY", "learning_light_repo_user");
CALL drop_index_if_exists ( "PRIMARY", "learning_lo_types");
CALL drop_index_if_exists ( "PRIMARY", "learning_menucourse_under");
CALL drop_index_if_exists ( "PRIMARY", "learning_menucustom_under");
CALL drop_index_if_exists ( "PRIMARY", "learning_middlearea");
CALL drop_index_if_exists ( "PRIMARY", "learning_organization_access");
CALL drop_index_if_exists ( "PRIMARY", "learning_pollquest_extra");
CALL drop_index_if_exists ( "PRIMARY", "learning_polltrack_answer");
CALL drop_index_if_exists ( "PRIMARY", "learning_quest_type_poll");
CALL drop_index_if_exists ( "PRIMARY", "learning_report_schedule_recipient");
CALL drop_index_if_exists ( "PRIMARY", "learning_reservation_perm");
CALL drop_index_if_exists ( "PRIMARY", "learning_reservation_subscribed");
CALL drop_index_if_exists ( "PRIMARY", "learning_scorm_tracking_history");
CALL drop_index_if_exists ( "PRIMARY", "learning_statuschangelog");
CALL drop_index_if_exists ( "PRIMARY", "learning_teacher_profile");
CALL drop_index_if_exists ( "PRIMARY", "learning_testquest_extra");
CALL drop_index_if_exists ( "PRIMARY", "learning_testtrack_answer");
CALL drop_index_if_exists ( "PRIMARY", "learning_testtrack_page");
CALL drop_index_if_exists ( "PRIMARY", "learning_quest_type");
DROP PROCEDURE
                IF
                EXISTS `drop_index_if_exists`;;
CREATE TABLE IF NOT EXISTS core_domain_configs (
            `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `title` varchar(255),
            `domain` varchar(255),
            `parentId` int NULL DEFAULT NULL,
            `template` varchar(255),
            `orgId` int NULL DEFAULT NULL,
            `mailConfigId` int NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS core_mail_configs (
            `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `title` varchar(255),
            `system` boolean not null default 0
            )ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS core_mail_configs_fields (
            `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `mailConfigId` int,
            `type` varchar(255),
            `value` varchar(255)
            )ENGINE=InnoDB DEFAULT CHARSET=utf8;
ALTER TABLE conference_booking ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE room_id room_id INT NOT NULL, CHANGE platform platform VARCHAR(255) NOT NULL, CHANGE module module VARCHAR(100) NOT NULL, CHANGE user_idst user_idst INT NOT NULL, CHANGE approved approved TINYINT(1) NOT NULL;
ALTER TABLE conference_menu ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(255) NOT NULL, CHANGE image image VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE conference_menu_under ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idMenu idMenu INT NOT NULL, CHANGE module_name module_name VARCHAR(255) NOT NULL, CHANGE default_name default_name VARCHAR(255) NOT NULL, CHANGE default_op default_op VARCHAR(255) NOT NULL, CHANGE associated_token associated_token VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE class_file class_file VARCHAR(255) NOT NULL, CHANGE class_name class_name VARCHAR(255) NOT NULL;
ALTER TABLE conference_room ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCal idCal BIGINT NOT NULL, CHANGE idCourse idCourse BIGINT NOT NULL, CHANGE idSt idSt BIGINT NOT NULL, CHANGE bookable bookable TINYINT(1) NOT NULL;
ALTER TABLE conference_rules_admin ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
CREATE INDEX server_status_idx ON conference_rules_admin (server_status);
ALTER TABLE conference_rules_room ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE room_name room_name VARCHAR(255) NOT NULL, CHANGE id_source id_source INT NOT NULL, CHANGE room_parent room_parent INT NOT NULL;
ALTER TABLE conference_rules_root ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE max_user_at_time max_user_at_time INT UNSIGNED NOT NULL, CHANGE max_room_at_time max_room_at_time INT UNSIGNED NOT NULL, CHANGE max_subroom_for_room max_subroom_for_room INT UNSIGNED NOT NULL;
CREATE INDEX system_type_idx ON conference_rules_root (system_type);
ALTER TABLE conference_rules_user ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE last_hit last_hit INT NOT NULL, CHANGE id_room id_room INT NOT NULL, CHANGE userid userid VARCHAR(255) NOT NULL, CHANGE user_ip user_ip VARCHAR(15) NOT NULL, CHANGE first_name first_name VARCHAR(255) NOT NULL, CHANGE last_name last_name VARCHAR(255) NOT NULL, CHANGE level level INT NOT NULL, CHANGE auto_reload auto_reload TINYINT(1) NOT NULL;
ALTER TABLE core_admin_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst_user idst_user INT NOT NULL, CHANGE type_of_entry type_of_entry VARCHAR(50) NOT NULL, CHANGE id_entry id_entry INT NOT NULL;
CREATE INDEX idst_user_idx ON core_admin_course (idst_user);
CREATE INDEX type_of_entry_idx ON core_admin_course (type_of_entry);
CREATE INDEX id_entry_idx ON core_admin_course (id_entry);
ALTER TABLE core_admin_tree ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst VARCHAR(11) NOT NULL, CHANGE idstAdmin idstAdmin VARCHAR(11) NOT NULL;
CREATE INDEX idst_idx ON core_admin_tree (idst);
CREATE INDEX idstAdmin_idx ON core_admin_tree (idstAdmin);
ALTER TABLE core_calendar ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_code ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE code code VARCHAR(255) NOT NULL, CHANGE idCodeGroup idCodeGroup INT NOT NULL, CHANGE used used TINYINT(1) NOT NULL, CHANGE unlimitedUse unlimitedUse TINYINT(1) NOT NULL;
CREATE INDEX code_idx ON core_code (code);
ALTER TABLE core_code_association ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE code code VARCHAR(255) NOT NULL, CHANGE idUser idUser INT NOT NULL;
CREATE INDEX code_idx ON core_code_association (code);
CREATE INDEX id_user_idx ON core_code_association (idUser);
ALTER TABLE core_code_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCodeGroup idCodeGroup INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL;
ALTER TABLE core_code_groups ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL;
ALTER TABLE core_code_org ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCodeGroup idCodeGroup INT NOT NULL, CHANGE idOrg idOrg INT NOT NULL;
CREATE INDEX id_codegroup_idx ON core_code_org (idCodeGroup);
CREATE INDEX id_org_idx ON core_code_org (idOrg);
ALTER TABLE core_connection ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(50) NOT NULL, CHANGE type type VARCHAR(50) NOT NULL;
CREATE INDEX name_idx ON core_connection (name);
ALTER TABLE core_connector ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE type type VARCHAR(25) NOT NULL, CHANGE file file VARCHAR(255) NOT NULL, CHANGE class class VARCHAR(50) NOT NULL;
CREATE INDEX type_idx ON core_connector (type);
ALTER TABLE core_country ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name_country name_country VARCHAR(64) NOT NULL, CHANGE iso_code_country iso_code_country VARCHAR(3) NOT NULL, CHANGE id_zone id_zone INT NOT NULL;
ALTER TABLE core_customfield ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE code code VARCHAR(255) NOT NULL, CHANGE type_field type_field VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE use_multilang use_multilang TINYINT(1) NOT NULL;
ALTER TABLE core_customfield_area ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE area_code area_code VARCHAR(255) NOT NULL, CHANGE area_name area_name VARCHAR(255) NOT NULL, CHANGE area_table area_table VARCHAR(255) NOT NULL, CHANGE area_field area_field VARCHAR(255) NOT NULL;
ALTER TABLE core_customfield_entry ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_field id_field VARCHAR(11) NOT NULL, CHANGE id_obj id_obj INT NOT NULL;
ALTER TABLE core_customfield_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_field id_field INT NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL;
ALTER TABLE core_customfield_son ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE code code VARCHAR(255) NOT NULL, CHANGE id_field id_field INT NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE core_customfield_son_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_field_son id_field_son INT NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL;
ALTER TABLE core_customfield_type ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE type_field type_field VARCHAR(255) NOT NULL, CHANGE type_file type_file VARCHAR(255) NOT NULL, CHANGE type_class type_class VARCHAR(255) NOT NULL;
CREATE INDEX type_field_idx ON core_customfield_type (type_field);
ALTER TABLE core_db_upgrades ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_deleted_user ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE userid userid VARCHAR(255) NOT NULL, CHANGE firstname firstname VARCHAR(255) NOT NULL, CHANGE lastname lastname VARCHAR(255) NOT NULL, CHANGE pass pass VARCHAR(50) NOT NULL, CHANGE email email VARCHAR(255) NOT NULL, CHANGE photo photo VARCHAR(255) NOT NULL, CHANGE avatar avatar VARCHAR(255) NOT NULL, CHANGE level level INT NOT NULL, CHANGE valid valid TINYINT(1) NOT NULL, CHANGE deleted_by deleted_by INT NOT NULL;
ALTER TABLE core_domain_configs CHANGE updated_at updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_event ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idClass idClass INT NOT NULL, CHANGE module module VARCHAR(50) NOT NULL, CHANGE section section VARCHAR(50) NOT NULL, CHANGE description description VARCHAR(255) NOT NULL;
ALTER TABLE core_event_class ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE class class VARCHAR(50) NOT NULL, CHANGE platform platform VARCHAR(50) NOT NULL;
ALTER TABLE core_event_consumer ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE consumer_class consumer_class VARCHAR(50) NOT NULL, CHANGE consumer_file consumer_file VARCHAR(255) NOT NULL;
ALTER TABLE core_event_consumer_class ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idConsumer idConsumer INT NOT NULL, CHANGE idClass idClass INT NOT NULL;
CREATE INDEX id_consumer_idx ON core_event_consumer_class (idConsumer);
CREATE INDEX id_class_idx ON core_event_consumer_class (idClass);
ALTER TABLE core_event_manager ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idClass idClass INT NOT NULL, CHANGE recipients recipients VARCHAR(255) NOT NULL, CHANGE show_level show_level LONGTEXT NOT NULL COMMENT '(DC2Type:simple_array)';
ALTER TABLE core_event_property ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE property_name property_name VARCHAR(50) NOT NULL, CHANGE idEvent idEvent INT NOT NULL;
CREATE INDEX property_name_idx ON core_event_property (property_name);
CREATE INDEX id_event_idx ON core_event_property (idEvent);
ALTER TABLE core_event_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE idEventMgr idEventMgr INT NOT NULL, CHANGE channel channel LONGTEXT NOT NULL COMMENT '(DC2Type:simple_array)';
CREATE INDEX idst_idx ON core_event_user (idst);
CREATE INDEX id_event_mgr_idx ON core_event_user (idEventMgr);
ALTER TABLE core_field ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_common id_common INT NOT NULL, CHANGE type_field type_field VARCHAR(255) NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE use_multilang use_multilang TINYINT(1) NOT NULL;
ALTER TABLE core_field_son ADD selected INT NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idField idField INT NOT NULL, CHANGE id_common_son id_common_son INT NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE core_field_type ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE type_field type_field VARCHAR(255) NOT NULL, CHANGE type_file type_file VARCHAR(255) NOT NULL, CHANGE type_class type_class VARCHAR(255) NOT NULL;
CREATE INDEX type_field_idx ON core_field_type (type_field);
ALTER TABLE core_field_userentry ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_common id_common INT NOT NULL, CHANGE id_common_son id_common_son INT NOT NULL, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX id_common_idx ON core_field_userentry (id_common);
CREATE INDEX id_common_son_idx ON core_field_userentry (id_common_son);
CREATE INDEX id_user_idx ON core_field_userentry (id_user);
ALTER TABLE core_fncrole ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_fncrole id_fncrole INT UNSIGNED NOT NULL, CHANGE id_group id_group INT UNSIGNED NOT NULL;
CREATE INDEX id_fncrole_idx ON core_fncrole (id_fncrole);
CREATE INDEX id_group_idx ON core_fncrole (id_group);
ALTER TABLE core_fncrole_competence ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_fncrole id_fncrole INT UNSIGNED NOT NULL, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE score score INT UNSIGNED NOT NULL, CHANGE expiration expiration INT UNSIGNED NOT NULL;
CREATE INDEX id_fncrole_idx ON core_fncrole_competence (id_fncrole);
CREATE INDEX id_competence_idx ON core_fncrole_competence (id_competence);
ALTER TABLE core_fncrole_group ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_fncrole_group_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_group id_group INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL;
ALTER TABLE core_fncrole_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_fncrole id_fncrole INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL;
CREATE INDEX id_fncrole_idx ON core_fncrole_lang (id_fncrole);
CREATE INDEX lang_code_idx ON core_fncrole_lang (lang_code);
ALTER TABLE core_group ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE groupid groupid VARCHAR(255) NOT NULL;
ALTER TABLE core_group_fields ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE id_field id_field INT NOT NULL, CHANGE user_inherit user_inherit TINYINT(1) NOT NULL;
CREATE INDEX idst_idx ON core_group_fields (idst);
CREATE INDEX id_field_idx ON core_group_fields (id_field);
ALTER TABLE core_group_members ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE idstMember idstMember INT NOT NULL, CHANGE filter filter VARCHAR(50) NOT NULL;
CREATE UNIQUE INDEX unique_relation ON core_group_members (idst, idstMember);
ALTER TABLE core_group_user_waiting ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst_group idst_group INT NOT NULL, CHANGE idst_user idst_user INT NOT NULL;
CREATE INDEX idst_group_idx ON core_group_user_waiting (idst_group);
CREATE INDEX idst_user_idx ON core_group_user_waiting (idst_user);
ALTER TABLE core_hteditor ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE hteditor hteditor VARCHAR(255) NOT NULL, CHANGE hteditorname hteditorname VARCHAR(255) NOT NULL;
CREATE INDEX hteditor_idx ON core_hteditor (hteditor);
ALTER TABLE core_lang_language ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE lang_description lang_description VARCHAR(255) NOT NULL, CHANGE lang_browsercode lang_browsercode VARCHAR(50) NOT NULL;
CREATE INDEX lang_code_idx ON core_lang_language (lang_code);
ALTER TABLE core_lang_text ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE text_key text_key VARCHAR(255) NOT NULL, CHANGE text_module text_module VARCHAR(50) NOT NULL, CHANGE text_attributes text_attributes LONGTEXT NOT NULL COMMENT '(DC2Type:simple_array)', CHANGE plugin_id plugin_id INT NOT NULL;
ALTER TABLE core_lang_translation ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_text id_text INT NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL;
CREATE INDEX id_text_idx ON core_lang_translation (id_text);
CREATE INDEX lang_code_idx ON core_lang_translation (lang_code);
ALTER TABLE core_menu ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(255) NOT NULL, CHANGE image image VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE core_menu_under ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idMenu idMenu INT NOT NULL, CHANGE default_name default_name VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE core_message ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE sender sender INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE attach attach VARCHAR(255) NOT NULL, CHANGE priority priority INT NOT NULL;
ALTER TABLE core_message_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idMessage idMessage INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE `read` `read` TINYINT(1) NOT NULL, CHANGE deleted deleted TINYINT(1) NOT NULL;
CREATE INDEX id_message_idx ON core_message_user (idMessage);
CREATE INDEX id_user_idx ON core_message_user (idUser);
ALTER TABLE core_newsletter ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_send id_send INT NOT NULL, CHANGE sub sub VARCHAR(255) NOT NULL, CHANGE fromemail fromemail VARCHAR(255) NOT NULL, CHANGE language language VARCHAR(255) NOT NULL, CHANGE tot tot INT NOT NULL;
ALTER TABLE core_newsletter_sendto ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_send id_send INT NOT NULL, CHANGE idst idst INT NOT NULL;
CREATE INDEX id_send_idx ON core_newsletter_sendto (id_send);
CREATE INDEX idst_idx ON core_newsletter_sendto (idst);
ALTER TABLE core_org_chart ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_dir id_dir INT NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL;
CREATE INDEX id_dir_idx ON core_org_chart (id_dir);
CREATE INDEX lang_code_idx ON core_org_chart (lang_code);
ALTER TABLE core_org_chart_field ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE id_field id_field VARCHAR(11) NOT NULL;
CREATE INDEX idst_idx ON core_org_chart_field (idst);
CREATE INDEX id_field_idx ON core_org_chart_field (id_field);
ALTER TABLE core_org_chart_fieldentry ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_common id_common VARCHAR(11) NOT NULL, CHANGE id_common_son id_common_son INT NOT NULL, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX id_common_idx ON core_org_chart_fieldentry (id_common);
CREATE INDEX id_common_son_idx ON core_org_chart_fieldentry (id_common_son);
CREATE INDEX id_user_idx ON core_org_chart_fieldentry (id_user);
ALTER TABLE core_org_chart_tree ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParent idParent INT NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE iLeft iLeft INT NOT NULL, CHANGE iRight iRight INT NOT NULL, CHANGE code code VARCHAR(255) NOT NULL, CHANGE idst_oc idst_oc INT NOT NULL, CHANGE idst_ocd idst_ocd INT NOT NULL;
ALTER TABLE core_password_history ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst_user idst_user INT NOT NULL, CHANGE passw passw VARCHAR(100) NOT NULL, CHANGE changed_by changed_by INT NOT NULL;
CREATE INDEX idst_user_idx ON core_password_history (idst_user);
ALTER TABLE core_platform ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE platform platform VARCHAR(255) NOT NULL, CHANGE class_file class_file VARCHAR(255) NOT NULL, CHANGE class_name class_name VARCHAR(255) NOT NULL, CHANGE class_file_menu class_file_menu VARCHAR(255) NOT NULL, CHANGE class_name_menu class_name_menu VARCHAR(255) NOT NULL, CHANGE class_name_menu_managment class_name_menu_managment VARCHAR(255) NOT NULL, CHANGE file_class_config file_class_config VARCHAR(255) NOT NULL, CHANGE class_name_config class_name_config VARCHAR(255) NOT NULL, CHANGE var_default_template var_default_template VARCHAR(255) NOT NULL, CHANGE class_default_admin class_default_admin VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
CREATE INDEX platform_idx ON core_platform (platform);
ALTER TABLE core_plugin ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_privacypolicy ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(255) NOT NULL, CHANGE is_default is_default INT NOT NULL;
ALTER TABLE core_privacypolicy_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_policy id_policy INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL;
CREATE INDEX id_policy_idx ON core_privacypolicy_lang (id_policy);
CREATE INDEX lang_code_idx ON core_privacypolicy_lang (lang_code);
ALTER TABLE core_privacypolicy_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_pwd_recover ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst_user idst_user INT NOT NULL, CHANGE random_code random_code VARCHAR(255) NOT NULL;
CREATE INDEX idst_user_idx ON core_pwd_recover (idst_user);
ALTER TABLE core_reg_list ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE region_id region_id VARCHAR(100) NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE region_desc region_desc VARCHAR(255) NOT NULL, CHANGE default_region default_region TINYINT(1) NOT NULL, CHANGE browsercode browsercode VARCHAR(255) NOT NULL;
CREATE INDEX region_id_idx ON core_reg_list (region_id);
ALTER TABLE core_reg_setting ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE region_id region_id VARCHAR(100) NOT NULL, CHANGE val_name val_name VARCHAR(100) NOT NULL, CHANGE value value VARCHAR(255) NOT NULL;
CREATE INDEX region_id_idx ON core_reg_setting (region_id);
CREATE INDEX val_name_idx ON core_reg_setting (val_name);
ALTER TABLE core_requests ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_rest_authentication ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE token token VARCHAR(255) NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE user_level user_level INT NOT NULL;
CREATE INDEX token_idx ON core_rest_authentication (token);
ALTER TABLE core_revision ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE parent_id parent_id INT NOT NULL, CHANGE version version INT NOT NULL, CHANGE sub_key sub_key VARCHAR(80) NOT NULL, CHANGE author author INT NOT NULL;
CREATE INDEX type_idx ON core_revision (type);
CREATE INDEX parent_id_idx ON core_revision (parent_id);
CREATE INDEX version_idx ON core_revision (version);
CREATE INDEX sub_key_idx ON core_revision (sub_key);
ALTER TABLE core_role ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE roleid roleid VARCHAR(255) NOT NULL;
CREATE INDEX idPlugin_idx ON core_role (idPlugin);
CREATE INDEX idst_idx ON core_role (idst);
CREATE INDEX roleid_idx ON core_role (roleid);
ALTER TABLE core_role_members ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT NOT NULL, CHANGE idstMember idstMember INT NOT NULL;
CREATE UNIQUE INDEX idst ON core_role_members (idst, idstMember);
ALTER TABLE core_rules ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE rule_type rule_type VARCHAR(10) NOT NULL, CHANGE rule_active rule_active TINYINT(1) NOT NULL;
ALTER TABLE core_rules_entity ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_rule id_rule INT NOT NULL, CHANGE id_entity id_entity VARCHAR(50) NOT NULL;
CREATE INDEX id_rule_idx ON core_rules_entity (id_rule);
CREATE INDEX id_entity_idx ON core_rules_entity (id_entity);
ALTER TABLE core_rules_log ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE log_action log_action VARCHAR(255) NOT NULL;
ALTER TABLE core_setting ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE param_name param_name VARCHAR(255) NOT NULL, CHANGE regroup regroup INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE hide_in_modify hide_in_modify TINYINT(1) NOT NULL;
CREATE INDEX param_name_idx ON core_setting (param_name);
ALTER TABLE core_setting_group ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE path_name path_name VARCHAR(255) NOT NULL, CHANGE idst idst INT NOT NULL;
CREATE INDEX path_name_idx ON core_setting_group (path_name);
CREATE INDEX idst_idx ON core_setting_group (idst);
ALTER TABLE core_setting_list ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE path_name path_name VARCHAR(255) NOT NULL, CHANGE label label VARCHAR(255) NOT NULL, CHANGE type type VARCHAR(255) NOT NULL, CHANGE visible visible TINYINT(1) NOT NULL, CHANGE load_at_startup load_at_startup TINYINT(1) NOT NULL, CHANGE sequence sequence INT NOT NULL;
CREATE INDEX path_name_idx ON core_setting_list (path_name);
ALTER TABLE core_setting_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE path_name path_name VARCHAR(255) NOT NULL, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX path_name_idx ON core_setting_user (path_name);
CREATE INDEX id_user_idx ON core_setting_user (id_user);
ALTER TABLE core_st ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE core_tag ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE tag_name tag_name VARCHAR(255) NOT NULL, CHANGE id_parent id_parent INT NOT NULL;
ALTER TABLE core_tag_relation ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_tag id_tag INT NOT NULL, CHANGE id_resource id_resource INT NOT NULL, CHANGE resource_type resource_type VARCHAR(255) NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE private private TINYINT(1) NOT NULL, CHANGE id_course id_course INT NOT NULL;
CREATE INDEX id_tag_idx ON core_tag_relation (id_tag);
CREATE INDEX id_resource_idx ON core_tag_relation (id_resource);
CREATE INDEX resource_type_idx ON core_tag_relation (resource_type);
CREATE INDEX id_user_idx ON core_tag_relation (id_user);
ALTER TABLE core_tag_resource ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_resource id_resource INT NOT NULL, CHANGE resource_type resource_type VARCHAR(255) NOT NULL, CHANGE title title VARCHAR(255) NOT NULL;
CREATE INDEX id_resource_idx ON core_tag_resource (id_resource);
CREATE INDEX resource_type_idx ON core_tag_resource (resource_type);
ALTER TABLE core_task ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(50) NOT NULL, CHANGE description description VARCHAR(255) NOT NULL, CHANGE conn_source conn_source VARCHAR(50) NOT NULL, CHANGE conn_destination conn_destination VARCHAR(50) NOT NULL, CHANGE schedule schedule VARCHAR(50) NOT NULL, CHANGE import_type import_type VARCHAR(50) NOT NULL;
ALTER TABLE core_transaction ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_user id_user INT NOT NULL, CHANGE location location VARCHAR(10) NOT NULL, CHANGE paid paid TINYINT(1) NOT NULL;
ALTER TABLE core_transaction_info ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_trans id_trans INT NOT NULL, CHANGE id_course id_course INT NOT NULL, CHANGE id_date id_date INT NOT NULL, CHANGE id_edition id_edition INT NOT NULL, CHANGE code code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE price price VARCHAR(255) NOT NULL, CHANGE activated activated TINYINT(1) NOT NULL;
CREATE INDEX id_trans_idx ON core_transaction_info (id_trans);
CREATE INDEX id_course_idx ON core_transaction_info (id_course);
CREATE INDEX id_date_idx ON core_transaction_info (id_date);
CREATE INDEX id_edition_idx ON core_transaction_info (id_edition);
ALTER TABLE core_user ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE userid userid VARCHAR(255) NOT NULL, CHANGE firstname firstname VARCHAR(255) NOT NULL, CHANGE lastname lastname VARCHAR(255) NOT NULL, CHANGE pass pass VARCHAR(255) NOT NULL, CHANGE email email VARCHAR(255) NOT NULL, CHANGE avatar avatar VARCHAR(255) NOT NULL, CHANGE level level INT NOT NULL, CHANGE force_change force_change TINYINT(1) NOT NULL, CHANGE privacy_policy privacy_policy TINYINT(1) NOT NULL;
ALTER TABLE core_user_file ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE user_idst user_idst INT NOT NULL, CHANGE type type VARCHAR(20) NOT NULL, CHANGE fname fname VARCHAR(255) NOT NULL, CHANGE real_fname real_fname VARCHAR(255) NOT NULL, CHANGE media_url media_url VARCHAR(255) NOT NULL, CHANGE size size INT NOT NULL;
ALTER TABLE core_user_log_attempt ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE userid userid VARCHAR(255) NOT NULL, CHANGE attempt_number attempt_number INT NOT NULL, CHANGE user_ip user_ip VARCHAR(255) NOT NULL;
ALTER TABLE core_user_profileview ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_owner id_owner INT NOT NULL, CHANGE id_viewer id_viewer INT NOT NULL;
CREATE INDEX id_owner_idx ON core_user_profileview (id_owner);
CREATE INDEX id_viewer_idx ON core_user_profileview (id_viewer);
ALTER TABLE core_user_temp ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst idst INT AUTO_INCREMENT PRIMARY KEY NOT NULL, CHANGE userid userid VARCHAR(255) NOT NULL, CHANGE firstname firstname VARCHAR(100) NOT NULL, CHANGE lastname lastname VARCHAR(100) NOT NULL, CHANGE pass pass VARCHAR(255) NOT NULL, CHANGE email email VARCHAR(255) NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE random_code random_code VARCHAR(255) NOT NULL, CHANGE create_by_admin create_by_admin INT NOT NULL, CHANGE confirmed confirmed TINYINT(1) NOT NULL;
ALTER TABLE core_wiki ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE source_platform source_platform VARCHAR(255) NOT NULL, CHANGE public public TINYINT(1) NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE page_count page_count INT NOT NULL, CHANGE revision_count revision_count INT NOT NULL;
ALTER TABLE core_wiki_page ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE page_code page_code VARCHAR(60) NOT NULL, CHANGE parent_id parent_id INT NOT NULL, CHANGE page_path page_path VARCHAR(255) NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE wiki_id wiki_id INT NOT NULL;
ALTER TABLE core_wiki_page_info ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE page_id page_id INT NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE version version INT NOT NULL, CHANGE wiki_id wiki_id INT NOT NULL;
CREATE INDEX page_id_idx ON core_wiki_page_info (page_id);
CREATE INDEX language_idx ON core_wiki_page_info (language);
ALTER TABLE core_wiki_revision ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE wiki_id wiki_id INT NOT NULL, CHANGE page_id page_id INT NOT NULL, CHANGE version version INT NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE author author INT NOT NULL;
CREATE INDEX wiki_id_idx ON core_wiki_revision (wiki_id);
CREATE INDEX page_id_idx ON core_wiki_revision (page_id);
CREATE INDEX version_idx ON core_wiki_revision (version);
CREATE INDEX language_idx ON core_wiki_revision (language);
ALTER TABLE dashboard_block_config CHANGE dashboard_id dashboard_id BIGINT DEFAULT NULL, CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, CHANGE updated_at updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE dashboard_blocks CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, CHANGE updated_at updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE dashboard_layouts CHANGE `default` `default` TINYINT(1) NOT NULL, CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, CHANGE updated_at updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE dashboard_permission ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
CREATE INDEX dashboard_id_idx ON dashboard_block_config (dashboard_id);
ALTER TABLE learning_advice ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE author author INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE important important TINYINT(1) NOT NULL;
ALTER TABLE learning_adviceuser ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idAdvice idAdvice INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE archivied archivied TINYINT(1) NOT NULL;
CREATE INDEX idAdvice_idx ON learning_adviceuser (idAdvice);
CREATE INDEX idUser_idx ON learning_adviceuser (idUser);
ALTER TABLE learning_aggregated_cert_assign ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idUser idUser INT NOT NULL, CHANGE idCertificate idCertificate INT NOT NULL, CHANGE cert_file cert_file VARCHAR(255) NOT NULL;
CREATE INDEX id_user_idx ON learning_aggregated_cert_assign (idUser);
CREATE INDEX id_certificate_idx ON learning_aggregated_cert_assign (idCertificate);
CREATE INDEX id_association_idx ON learning_aggregated_cert_assign (idAssociation);
ALTER TABLE learning_aggregated_cert_course ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idAssociation idAssociation INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE idCourseEdition idCourseEdition INT NOT NULL;
ALTER TABLE learning_aggregated_cert_coursepath ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idAssociation idAssociation INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idCoursePath idCoursePath INT NOT NULL;
ALTER TABLE learning_aggregated_cert_metadata ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCertificate idCertificate INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL;
ALTER TABLE learning_assessment_rule ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE test_id test_id INT NOT NULL, CHANGE category_id category_id INT NOT NULL, CHANGE from_score from_score DOUBLE PRECISION NOT NULL, CHANGE to_score to_score DOUBLE PRECISION NOT NULL;
ALTER TABLE learning_assessment_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_assessment id_assessment INT NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE type_of type_of VARCHAR(255) NOT NULL;
CREATE INDEX id_assessment_idx ON learning_assessment_user (id_assessment);
CREATE INDEX id_user_idx ON learning_assessment_user (id_user);
ALTER TABLE learning_calendar ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL;
ALTER TABLE learning_catalogue ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(255) NOT NULL;
ALTER TABLE learning_catalogue_entry ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCatalogue idCatalogue INT NOT NULL, CHANGE idEntry idEntry INT NOT NULL;
CREATE INDEX type_of_entry_idx ON learning_catalogue_entry (type_of_entry);
CREATE INDEX id_catalogue_idx ON learning_catalogue_entry (idCatalogue);
CREATE INDEX id_entry_idx ON learning_catalogue_entry (idEntry);
ALTER TABLE learning_catalogue_member ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idst_member idst_member INT NOT NULL, CHANGE idCatalogue idCatalogue INT NOT NULL;
CREATE INDEX idst_member_idx ON learning_catalogue_member (idst_member);
CREATE INDEX id_catalogue_idx ON learning_catalogue_member (idCatalogue);
ALTER TABLE learning_category ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParent idParent INT DEFAULT NULL, CHANGE lev lev INT NOT NULL, CHANGE iLeft iLeft INT NOT NULL, CHANGE iRight iRight INT NOT NULL;
ALTER TABLE learning_certificate ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE code code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE base_language base_language VARCHAR(255) NOT NULL, CHANGE bgimage bgimage VARCHAR(255) NOT NULL, CHANGE meta meta TINYINT(1) NOT NULL, CHANGE user_release user_release TINYINT(1) NOT NULL;
ALTER TABLE learning_certificate_assign ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_certificate id_certificate INT NOT NULL, CHANGE id_course id_course INT NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE cert_file cert_file VARCHAR(255) NOT NULL;
CREATE INDEX id_certificate_idx ON learning_certificate_assign (id_certificate);
CREATE INDEX id_course_idx ON learning_certificate_assign (id_course);
CREATE INDEX id_user_idx ON learning_certificate_assign (id_user);
ALTER TABLE learning_certificate_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_certificate id_certificate INT NOT NULL, CHANGE id_course id_course INT NOT NULL, CHANGE available_for_status available_for_status TINYINT(1) NOT NULL, CHANGE point_required point_required INT NOT NULL, CHANGE minutes_required minutes_required INT NOT NULL;
CREATE INDEX id_certificate_idx ON learning_certificate_course (id_certificate);
CREATE INDEX id_course_idx ON learning_certificate_course (id_course);
ALTER TABLE learning_certificate_tags ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE file_name file_name VARCHAR(255) NOT NULL, CHANGE class_name class_name VARCHAR(255) NOT NULL;
CREATE INDEX file_name_idx ON learning_certificate_tags (file_name);
ALTER TABLE learning_class_location ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE location location VARCHAR(255) NOT NULL;
ALTER TABLE learning_classroom ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(255) NOT NULL, CHANGE location_id location_id INT NOT NULL, CHANGE room room VARCHAR(255) NOT NULL, CHANGE street street VARCHAR(255) NOT NULL, CHANGE city city VARCHAR(255) NOT NULL, CHANGE state state VARCHAR(255) NOT NULL, CHANGE zip_code zip_code VARCHAR(255) NOT NULL, CHANGE phone phone VARCHAR(255) NOT NULL, CHANGE fax fax VARCHAR(255) NOT NULL, CHANGE capacity capacity VARCHAR(255) NOT NULL, CHANGE responsable responsable VARCHAR(255) NOT NULL;
ALTER TABLE learning_classroom_calendar ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE classroom_id classroom_id INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE owner owner INT NOT NULL;
ALTER TABLE learning_comment_ajax ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE resource_type resource_type VARCHAR(50) NOT NULL, CHANGE external_key external_key VARCHAR(200) NOT NULL, CHANGE id_author id_author INT NOT NULL, CHANGE history_tree history_tree VARCHAR(255) NOT NULL, CHANGE id_parent id_parent INT NOT NULL, CHANGE moderated moderated TINYINT(1) NOT NULL;
ALTER TABLE learning_commontrack ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idReference idReference INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idTrack idTrack INT NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE status status VARCHAR(20) NOT NULL;
CREATE INDEX id_track_idx ON learning_commontrack (idTrack);
CREATE INDEX object_type_idx ON learning_commontrack (objectType);
ALTER TABLE learning_communication ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL, CHANGE type_of type_of VARCHAR(15) NOT NULL, CHANGE id_resource id_resource INT NOT NULL, CHANGE id_category id_category INT UNSIGNED NOT NULL, CHANGE id_course id_course INT UNSIGNED NOT NULL;
ALTER TABLE learning_communication_access ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_comm id_comm INT NOT NULL, CHANGE idst idst INT NOT NULL;
ALTER TABLE learning_communication_category ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_parent id_parent INT UNSIGNED NOT NULL, CHANGE level level INT UNSIGNED NOT NULL, CHANGE iLeft iLeft INT UNSIGNED NOT NULL, CHANGE iRight iRight INT UNSIGNED NOT NULL;
ALTER TABLE learning_communication_category_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_category id_category INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE translation translation VARCHAR(255) NOT NULL;
CREATE INDEX id_category_idx ON learning_communication_category_lang (id_category);
CREATE INDEX lang_code_idx ON learning_communication_category_lang (lang_code);
ALTER TABLE learning_communication_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_comm id_comm INT DEFAULT NULL, CHANGE lang_code lang_code VARCHAR(255) DEFAULT NULL, CHANGE title title VARCHAR(255) DEFAULT NULL, CHANGE description description TEXT DEFAULT NULL;
ALTER TABLE learning_communication_track ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idReference idReference INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idTrack idTrack INT NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE status status VARCHAR(20) NOT NULL;
CREATE INDEX idReference ON learning_communication_track (idReference);
CREATE INDEX idUser ON learning_communication_track (idUser);
ALTER TABLE learning_competence ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_category id_category INT UNSIGNED NOT NULL, CHANGE score score DOUBLE PRECISION NOT NULL, CHANGE expiration expiration INT UNSIGNED NOT NULL;
ALTER TABLE learning_competence_category ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_parent id_parent INT UNSIGNED NOT NULL, CHANGE level level INT UNSIGNED NOT NULL, CHANGE iLeft iLeft INT UNSIGNED NOT NULL, CHANGE iRight iRight INT UNSIGNED NOT NULL;
ALTER TABLE learning_competence_category_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_category id_category INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL;
CREATE INDEX id_category_idx ON learning_competence_category_lang (id_category);
CREATE INDEX lang_code_idx ON learning_competence_category_lang (lang_code);
ALTER TABLE learning_competence_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE id_course id_course INT UNSIGNED NOT NULL, CHANGE score score DOUBLE PRECISION NOT NULL, CHANGE retraining retraining TINYINT(1) NOT NULL;
CREATE INDEX id_competence_idx ON learning_competence_course (id_competence);
CREATE INDEX id_course_idx ON learning_competence_course (id_course);
ALTER TABLE learning_competence_lang ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL;
CREATE INDEX id_competence_idx ON learning_competence_lang (id_competence);
CREATE INDEX lang_code_idx ON learning_competence_lang (lang_code);
ALTER TABLE learning_competence_required ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE idst idst INT UNSIGNED NOT NULL, CHANGE type_of type_of VARCHAR(255) NOT NULL;
CREATE INDEX idst_idx ON learning_competence_required (idst);
CREATE INDEX id_competence_idx ON learning_competence_required (id_competence);
ALTER TABLE learning_competence_track ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE id_user id_user INT UNSIGNED NOT NULL, CHANGE operation operation VARCHAR(255) NOT NULL, CHANGE id_course id_course INT NOT NULL, CHANGE assigned_by assigned_by INT NOT NULL, CHANGE score_assigned score_assigned DOUBLE PRECISION NOT NULL, CHANGE score_total score_total DOUBLE PRECISION NOT NULL;
ALTER TABLE learning_competence_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_competence id_competence INT UNSIGNED NOT NULL, CHANGE id_user id_user INT UNSIGNED NOT NULL, CHANGE score_got score_got DOUBLE PRECISION NOT NULL;
CREATE INDEX id_competence_idx ON learning_competence_user (id_competence);
CREATE INDEX id_user_idx ON learning_competence_user (id_user);
ALTER TABLE learning_course ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCategory idCategory INT NOT NULL, CHANGE code code VARCHAR(50) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE lang_code lang_code VARCHAR(100) NOT NULL, CHANGE status status INT NOT NULL, CHANGE level_show_user level_show_user INT NOT NULL, CHANGE subscribe_method subscribe_method TINYINT(1) NOT NULL, CHANGE linkSponsor linkSponsor VARCHAR(255) NOT NULL, CHANGE imgSponsor imgSponsor VARCHAR(255) NOT NULL, CHANGE img_course img_course VARCHAR(255) NOT NULL, CHANGE img_material img_material VARCHAR(255) NOT NULL, CHANGE img_othermaterial img_othermaterial VARCHAR(255) NOT NULL, CHANGE course_demo course_demo VARCHAR(255) NOT NULL, CHANGE mediumTime mediumTime INT UNSIGNED NOT NULL, CHANGE permCloseLO permCloseLO TINYINT(1) NOT NULL, CHANGE userStatusOp userStatusOp INT NOT NULL, CHANGE show_time show_time TINYINT(1) NOT NULL, CHANGE show_who_online show_who_online TINYINT(1) NOT NULL, CHANGE show_extra_info show_extra_info TINYINT(1) NOT NULL, CHANGE show_rules show_rules TINYINT(1) NOT NULL, CHANGE hour_begin hour_begin VARCHAR(5) NOT NULL, CHANGE hour_end hour_end VARCHAR(5) NOT NULL, CHANGE valid_time valid_time INT NOT NULL, CHANGE max_num_subscribe max_num_subscribe INT NOT NULL, CHANGE min_num_subscribe min_num_subscribe INT NOT NULL, CHANGE max_sms_budget max_sms_budget DOUBLE PRECISION NOT NULL, CHANGE selling selling TINYINT(1) NOT NULL, CHANGE prize prize VARCHAR(255) NOT NULL, CHANGE policy_point policy_point VARCHAR(255) NOT NULL, CHANGE point_to_all point_to_all INT NOT NULL, CHANGE course_edition course_edition TINYINT(1) NOT NULL, CHANGE classrooms classrooms VARCHAR(255) NOT NULL, CHANGE certificates certificates VARCHAR(255) NOT NULL, CHANGE security_code security_code VARCHAR(255) NOT NULL, CHANGE used_space used_space VARCHAR(255) NOT NULL, CHANGE course_vote course_vote DOUBLE PRECISION NOT NULL, CHANGE allow_overbooking allow_overbooking TINYINT(1) NOT NULL, CHANGE can_subscribe can_subscribe TINYINT(1) NOT NULL, CHANGE advance advance VARCHAR(255) NOT NULL, CHANGE autoregistration_code autoregistration_code VARCHAR(255) NOT NULL, CHANGE direct_play direct_play TINYINT(1) NOT NULL, CHANGE use_logo_in_courselist use_logo_in_courselist TINYINT(1) NOT NULL, CHANGE show_result show_result TINYINT(1) NOT NULL, CHANGE credits credits DOUBLE PRECISION NOT NULL, CHANGE auto_unsubscribe auto_unsubscribe TINYINT(1) NOT NULL, CHANGE sendCalendar sendCalendar TINYINT(1) DEFAULT NULL;
ALTER TABLE learning_course_date ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT UNSIGNED NOT NULL, CHANGE code code VARCHAR(255) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE max_par max_par INT NOT NULL, CHANGE price price VARCHAR(255) NOT NULL, CHANGE overbooking overbooking TINYINT(1) NOT NULL, CHANGE test_type test_type TINYINT(1) NOT NULL, CHANGE status status INT UNSIGNED NOT NULL, CHANGE medium_time medium_time INT NOT NULL, CHANGE calendarId calendarId VARCHAR(255) NOT NULL;
ALTER TABLE learning_course_date_day CHANGE id_day id_day INT NOT NULL, CHANGE id_date id_date INT NOT NULL, CHANGE classroom classroom INT UNSIGNED NOT NULL, CHANGE deleted deleted TINYINT(1) DEFAULT NULL, CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, CHANGE updated_at updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE learning_course_date_presence ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_date id_date INT UNSIGNED NOT NULL, CHANGE id_user id_user INT UNSIGNED NOT NULL, CHANGE id_day id_day INT UNSIGNED NOT NULL, CHANGE presence presence TINYINT(1) NOT NULL;
CREATE INDEX day_idx ON learning_course_date_presence (day);
CREATE INDEX id_date_idx ON learning_course_date_presence (id_date);
CREATE INDEX id_user_idx ON learning_course_date_presence (id_user);
ALTER TABLE learning_course_date_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_date id_date INT NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE subscribed_by subscribed_by INT UNSIGNED NOT NULL, CHANGE overbooking overbooking INT DEFAULT NULL;
CREATE INDEX id_date_idx ON learning_course_date_user (id_date);
CREATE INDEX id_user_idx ON learning_course_date_user (id_user);
ALTER TABLE learning_course_editions  ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT NOT NULL, CHANGE code code VARCHAR(50) NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE status status INT NOT NULL, CHANGE max_num_subscribe max_num_subscribe INT NOT NULL, CHANGE min_num_subscribe min_num_subscribe INT NOT NULL, CHANGE price price VARCHAR(255) NOT NULL, CHANGE overbooking overbooking TINYINT(1) NOT NULL, CHANGE can_subscribe can_subscribe TINYINT(1) NOT NULL;
ALTER TABLE learning_course_editions_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_edition id_edition INT NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE subscribed_by subscribed_by INT UNSIGNED NOT NULL;
CREATE INDEX id_edition_idx ON learning_course_editions_user (id_edition);
CREATE INDEX id_user_idx ON learning_course_editions_user (id_user);
ALTER TABLE learning_course_file ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE path path VARCHAR(255) NOT NULL;
ALTER TABLE learning_coursepath ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE path_code path_code VARCHAR(255) NOT NULL, CHANGE path_name path_name VARCHAR(255) NOT NULL, CHANGE subscribe_method subscribe_method TINYINT(1) NOT NULL;
ALTER TABLE learning_coursepath_courses ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_path id_path INT NOT NULL, CHANGE id_item id_item INT NOT NULL, CHANGE in_slot in_slot INT NOT NULL, CHANGE sequence sequence INT NOT NULL;
CREATE INDEX id_path_idx ON learning_coursepath_courses (id_path);
CREATE INDEX id_item_idx ON learning_coursepath_courses (id_item);
CREATE INDEX in_slot_idx ON learning_coursepath_courses (in_slot);
ALTER TABLE learning_coursepath_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_path id_path INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE waiting waiting TINYINT(1) NOT NULL, CHANGE course_completed course_completed INT NOT NULL, CHANGE subscribed_by subscribed_by INT NOT NULL;
CREATE INDEX id_path_idx ON learning_coursepath_user (id_path);
CREATE INDEX id_user_idx ON learning_coursepath_user (idUser);
ALTER TABLE learning_coursereport ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE max_score max_score DOUBLE PRECISION NOT NULL, CHANGE required_score required_score DOUBLE PRECISION NOT NULL, CHANGE weight weight INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE id_source id_source VARCHAR(255) NOT NULL;
CREATE INDEX id_course_id_report_source_of_idx ON learning_coursereport (id_course,id_report,source_of);
CREATE INDEX id_course_id_report_source_of_id_source_idx ON learning_coursereport (id_course,id_report,source_of,id_source);
CREATE INDEX id_course_id_report_idx ON learning_coursereport (id_course,id_report);
ALTER TABLE learning_coursereport_score ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_report id_report INT NOT NULL, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX id_report_idx ON learning_coursereport_score (id_report);
CREATE INDEX id_user_idx ON learning_coursereport_score (id_user);
ALTER TABLE learning_courseuser ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE edition_id edition_id INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE level level INT NOT NULL, CHANGE status status INT NOT NULL, CHANGE waiting waiting TINYINT(1) NOT NULL, CHANGE subscribed_by subscribed_by INT NOT NULL, CHANGE absent absent TINYINT(1) NOT NULL, CHANGE cancelled_by cancelled_by INT NOT NULL, CHANGE new_forum_post new_forum_post INT NOT NULL, CHANGE requesting_unsubscribe requesting_unsubscribe TINYINT(1) NOT NULL;
CREATE INDEX edition_id_idx ON learning_courseuser (edition_id);
CREATE INDEX id_course_idx ON learning_courseuser (idCourse);
CREATE INDEX id_user_idx ON learning_courseuser (idUser);
ALTER TABLE learning_faq ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCategory idCategory INT NOT NULL, CHANGE question question VARCHAR(255) NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE learning_faq_cat ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL, CHANGE author author INT NOT NULL;
ALTER TABLE learning_forum ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE num_thread num_thread INT NOT NULL, CHANGE num_post num_post INT NOT NULL, CHANGE last_post last_post INT NOT NULL, CHANGE locked locked TINYINT(1) NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE emoticons emoticons VARCHAR(255) NOT NULL, CHANGE max_threads max_threads INT DEFAULT NULL, CHANGE threads_are_private threads_are_private TINYINT(1) DEFAULT NULL;
ALTER TABLE learning_forum_access ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idForum idForum INT NOT NULL, CHANGE idMember idMember INT NOT NULL;
CREATE INDEX id_forum_idx ON learning_forum_access (idForum);
CREATE INDEX id_member_idx ON learning_forum_access (idMember);
ALTER TABLE learning_forum_notifier ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_notify id_notify INT NOT NULL, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX id_notify_idx ON learning_forum_notifier (id_notify);
CREATE INDEX id_user_idx ON learning_forum_notifier (id_user);
CREATE INDEX notify_is_a_idx ON learning_forum_notifier (notify_is_a);
ALTER TABLE learning_forum_timing ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL;
CREATE INDEX id_user_idx ON learning_forum_timing (idUser);
CREATE INDEX id_course_idx ON learning_forum_timing (idCourse);
ALTER TABLE learning_forummessage ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idThread idThread INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE author author INT NOT NULL, CHANGE generator generator TINYINT(1) NOT NULL, CHANGE attach attach VARCHAR(255) NOT NULL, CHANGE locked locked TINYINT(1) NOT NULL, CHANGE modified_by modified_by INT NOT NULL;
ALTER TABLE learning_forumthread ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_edition id_edition INT NOT NULL, CHANGE idForum idForum INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE author author INT NOT NULL, CHANGE num_post num_post INT NOT NULL, CHANGE num_view num_view INT NOT NULL, CHANGE last_post last_post INT NOT NULL, CHANGE locked locked TINYINT(1) NOT NULL, CHANGE erased erased TINYINT(1) NOT NULL, CHANGE emoticons emoticons VARCHAR(255) NOT NULL, CHANGE rilevantForum rilevantForum TINYINT(1) NOT NULL, CHANGE privateThread privateThread TINYINT(1) NOT NULL;
ALTER TABLE learning_games ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL, CHANGE type_of type_of VARCHAR(15) NOT NULL, CHANGE id_resource id_resource INT NOT NULL, CHANGE play_chance play_chance VARCHAR(45) NOT NULL;
ALTER TABLE learning_games_access ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_game id_game INT NOT NULL, CHANGE idst idst INT NOT NULL;
CREATE INDEX id_game_idx ON learning_games_access (id_game);
CREATE INDEX idst_idx ON learning_games_access (idst);
ALTER TABLE learning_games_track ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idReference idReference INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idTrack idTrack INT NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE status status VARCHAR(20) NOT NULL, CHANGE num_attempts num_attempts INT NOT NULL;
CREATE INDEX id_track_idx ON learning_games_track (idTrack);
CREATE INDEX object_type_idx ON learning_games_track (objectType);
ALTER TABLE learning_glossary ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(150) NOT NULL, CHANGE author author INT NOT NULL;
ALTER TABLE learning_glossaryterm ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idGlossary idGlossary INT NOT NULL, CHANGE term term VARCHAR(255) NOT NULL;
ALTER TABLE learning_homerepo ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParent idParent INT NOT NULL, CHANGE path path VARCHAR(255) NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE idResource idResource INT NOT NULL, CHANGE idCategory idCategory INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idAuthor idAuthor INT NOT NULL, CHANGE version version VARCHAR(8) NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE resource resource VARCHAR(255) NOT NULL, CHANGE idOwner idOwner INT NOT NULL;
ALTER TABLE learning_htmlfront ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT NOT NULL;
CREATE INDEX id_course_idx ON learning_htmlfront (id_course);
ALTER TABLE learning_htmlpage ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(150) NOT NULL, CHANGE author author INT NOT NULL;
ALTER TABLE learning_htmlpage_attachment ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE learning_instmsg ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_sender id_sender INT NOT NULL, CHANGE id_receiver id_receiver INT NOT NULL, CHANGE status status SMALLINT NOT NULL;
ALTER TABLE learning_kb_rel ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE res_id res_id INT NOT NULL, CHANGE parent_id parent_id VARCHAR(45) NOT NULL;
CREATE INDEX res_id_idx ON learning_kb_rel (res_id);
CREATE INDEX parent_id_idx ON learning_kb_rel (parent_id);
CREATE INDEX rel_type_idx ON learning_kb_rel (rel_type);
ALTER TABLE learning_kb_res ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE r_name r_name VARCHAR(255) NOT NULL, CHANGE r_item_id r_item_id INT NOT NULL, CHANGE r_type r_type VARCHAR(45) NOT NULL, CHANGE r_env r_env VARCHAR(45) NOT NULL, CHANGE r_lang r_lang VARCHAR(50) NOT NULL, CHANGE force_visible force_visible TINYINT(1) NOT NULL, CHANGE is_mobile is_mobile TINYINT(1) NOT NULL, CHANGE is_categorized is_categorized TINYINT(1) NOT NULL;
ALTER TABLE learning_kb_tag ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE tag_name tag_name VARCHAR(255) NOT NULL;
ALTER TABLE learning_kb_tree ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE parent_id parent_id INT NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE iLeft iLeft INT NOT NULL, CHANGE iRight iRight INT NOT NULL;
ALTER TABLE learning_kb_tree_info ADD id INT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_dir id_dir INT NOT NULL, CHANGE lang_code lang_code VARCHAR(50) NOT NULL, CHANGE node_title node_title VARCHAR(255) NOT NULL;
ALTER TABLE learning_label ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_common_label id_common_label INT NOT NULL, CHANGE lang_code lang_code VARCHAR(255) NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE file_name file_name VARCHAR(255) NOT NULL, CHANGE sequence sequence INT UNSIGNED NOT NULL;
CREATE INDEX id_common_label_idx ON learning_label (id_common_label);
CREATE INDEX lang_code_idx ON learning_label (lang_code);
ALTER TABLE learning_label_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_common_label id_common_label INT NOT NULL, CHANGE id_course id_course INT NOT NULL;
CREATE INDEX id_common_label_idx ON learning_label_course (id_common_label);
CREATE INDEX id_course_idx ON learning_label_course (id_course);
ALTER TABLE learning_light_repo ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_course id_course INT NOT NULL, CHANGE repo_title repo_title VARCHAR(255) NOT NULL;
ALTER TABLE learning_light_repo_files ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_repository id_repository INT NOT NULL, CHANGE file_name file_name VARCHAR(255) NOT NULL, CHANGE id_author id_author INT NOT NULL;
ALTER TABLE learning_light_repo_user ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_repo id_repo INT NOT NULL, CHANGE id_user id_user INT NOT NULL, CHANGE repo_lock repo_lock TINYINT(1) NOT NULL;
CREATE INDEX id_repo_idx ON learning_light_repo_user (id_repo);
CREATE INDEX id_user_idx ON learning_light_repo_user (id_user);
ALTER TABLE learning_link ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCategory idCategory INT NOT NULL, CHANGE title title VARCHAR(150) NOT NULL, CHANGE link_address link_address VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE learning_link_cat ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(150) NOT NULL, CHANGE author author INT NOT NULL;
ALTER TABLE learning_lo_param ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParam idParam INT NOT NULL, CHANGE param_name param_name VARCHAR(20) NOT NULL, CHANGE param_value param_value VARCHAR(255) NOT NULL;
ALTER TABLE learning_lo_types ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE className className VARCHAR(20) NOT NULL, CHANGE fileName fileName VARCHAR(50) NOT NULL, CHANGE classNameTrack classNameTrack VARCHAR(255) NOT NULL, CHANGE fileNameTrack fileNameTrack VARCHAR(255) NOT NULL;
CREATE INDEX object_type_idx ON learning_lo_types (objectType);
ALTER TABLE learning_materials_lesson ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE author author INT NOT NULL, CHANGE title title VARCHAR(100) NOT NULL, CHANGE path path VARCHAR(255) NOT NULL;
ALTER TABLE learning_materials_track ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idResource idResource INT NOT NULL, CHANGE idReference idReference INT NOT NULL, CHANGE idUser idUser INT NOT NULL;
ALTER TABLE learning_menucourse_main ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE image image VARCHAR(255) NOT NULL;
ALTER TABLE learning_menucourse_under ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE idModule idModule INT NOT NULL, CHANGE idMain idMain INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE my_name my_name VARCHAR(255) NOT NULL;
CREATE INDEX id_course_idx ON learning_menucourse_under (idCourse);
CREATE INDEX id_module_idx ON learning_menucourse_under (idModule);
ALTER TABLE learning_menucustom ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL;
ALTER TABLE learning_menucustom_main ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCustom idCustom INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE image image VARCHAR(255) NOT NULL;
ALTER TABLE learning_menucustom_under ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCustom idCustom INT NOT NULL, CHANGE idModule idModule INT NOT NULL, CHANGE idMain idMain INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE my_name my_name VARCHAR(255) NOT NULL;
CREATE INDEX id_custom_idx ON learning_menucustom_under (idCustom);
CREATE INDEX id_module_idx ON learning_menucustom_under (idModule);
ALTER TABLE learning_middlearea ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE obj_index obj_index VARCHAR(255) NOT NULL, CHANGE disabled disabled TINYINT(1) NOT NULL, CHANGE is_home is_home TINYINT(1) NOT NULL;
CREATE INDEX obj_index_idx ON learning_middlearea (obj_index);
ALTER TABLE learning_module ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE module_name module_name VARCHAR(255) NOT NULL, CHANGE default_op default_op VARCHAR(255) NOT NULL, CHANGE default_name default_name VARCHAR(255) NOT NULL, CHANGE token_associated token_associated VARCHAR(100) NOT NULL, CHANGE file_name file_name VARCHAR(255) NOT NULL, CHANGE class_name class_name VARCHAR(255) NOT NULL, CHANGE module_info module_info VARCHAR(50) NOT NULL, CHANGE mvc_path mvc_path VARCHAR(255) NOT NULL;
ALTER TABLE learning_news_internal ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(100) NOT NULL, CHANGE language language VARCHAR(100) NOT NULL, CHANGE important important TINYINT(1) NOT NULL;
ALTER TABLE learning_notes ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE owner owner INT NOT NULL, CHANGE title title VARCHAR(150) NOT NULL;
ALTER TABLE learning_organization ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParent idParent INT NOT NULL, CHANGE path path VARCHAR(255) NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE idResource idResource INT NOT NULL, CHANGE idCategory idCategory INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idAuthor idAuthor INT NOT NULL, CHANGE version version VARCHAR(8) NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE resource resource VARCHAR(255) NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE prerequisites prerequisites VARCHAR(255) NOT NULL, CHANGE isTerminator isTerminator TINYINT(1) NOT NULL, CHANGE idParam idParam INT NOT NULL, CHANGE width width VARCHAR(4) NOT NULL, CHANGE height height VARCHAR(4) NOT NULL, CHANGE publish_for publish_for INT NOT NULL, CHANGE ignoreScore ignoreScore TINYINT(1) NOT NULL;
CREATE INDEX objectType_idRTesourse_idx ON learning_organization (objectType,idResource);
ALTER TABLE learning_organization_access ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE value value INT NOT NULL, CHANGE idOrgAccess idOrgAccess INT NOT NULL;
CREATE INDEX value_idx ON learning_organization_access (value);
CREATE INDEX kind_idx ON learning_organization_access (kind);
ALTER TABLE learning_poll ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE author author INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL;
ALTER TABLE learning_pollquest ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_poll id_poll INT NOT NULL, CHANGE id_category id_category INT NOT NULL, CHANGE type_quest type_quest VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE learning_pollquest_extra ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_quest id_quest INT NOT NULL, CHANGE id_answer id_answer INT NOT NULL;
CREATE INDEX id_quest_idx ON learning_pollquest_extra (id_quest);
CREATE INDEX id_answer_idx ON learning_pollquest_extra (id_answer);
ALTER TABLE learning_pollquestanswer ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_quest id_quest INT NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE learning_polltrack ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_user id_user INT NOT NULL, CHANGE id_reference id_reference INT NOT NULL, CHANGE id_poll id_poll INT NOT NULL;
ALTER TABLE learning_polltrack_answer ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_track id_track INT NOT NULL, CHANGE id_quest id_quest INT NOT NULL, CHANGE id_answer id_answer INT NOT NULL;
CREATE INDEX id_track_idx ON learning_polltrack_answer (id_track);
CREATE INDEX id_quest_idx ON learning_polltrack_answer (id_quest);
CREATE INDEX id_answer_idx ON learning_polltrack_answer (id_answer);
ALTER TABLE learning_prj ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE ptitle ptitle VARCHAR(255) NOT NULL, CHANGE pgroup pgroup INT NOT NULL, CHANGE pprog pprog TINYINT(1) NOT NULL, CHANGE psfiles psfiles TINYINT(1) NOT NULL, CHANGE pstasks pstasks TINYINT(1) NOT NULL, CHANGE psnews psnews TINYINT(1) NOT NULL, CHANGE pstodo pstodo TINYINT(1) NOT NULL, CHANGE psmsg psmsg TINYINT(1) NOT NULL, CHANGE cid cid INT NOT NULL;
ALTER TABLE learning_prj_files ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE pid pid INT NOT NULL, CHANGE fname fname VARCHAR(255) NOT NULL, CHANGE ftitle ftitle VARCHAR(255) NOT NULL, CHANGE fver fver VARCHAR(255) NOT NULL;
ALTER TABLE learning_prj_news ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE pid pid INT NOT NULL, CHANGE ntitle ntitle VARCHAR(255) NOT NULL;
ALTER TABLE learning_prj_tasks ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE pid pid INT NOT NULL, CHANGE tprog tprog TINYINT(1) NOT NULL, CHANGE tname tname VARCHAR(255) NOT NULL;
ALTER TABLE learning_prj_todo ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE pid pid INT NOT NULL, CHANGE ttitle ttitle VARCHAR(255) NOT NULL;
ALTER TABLE learning_prj_users ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE pid pid INT NOT NULL, CHANGE userid userid INT NOT NULL, CHANGE flag flag TINYINT(1) NOT NULL;
ALTER TABLE learning_quest_category ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE name name VARCHAR(100) NOT NULL, CHANGE author author INT NOT NULL;
CREATE INDEX type_quest_idx ON learning_quest_type (type_quest);
ALTER TABLE learning_quest_type ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE type_quest type_quest VARCHAR(255) NOT NULL, CHANGE type_file type_file VARCHAR(255) NOT NULL, CHANGE type_class type_class VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
ALTER TABLE learning_quest_type_poll ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE type_quest type_quest VARCHAR(255) NOT NULL, CHANGE type_file type_file VARCHAR(255) NOT NULL, CHANGE type_class type_class VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL;
CREATE INDEX type_quest_idx ON learning_quest_type_poll (type_quest);
ALTER TABLE learning_repo ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idParent idParent INT NOT NULL, CHANGE path path VARCHAR(255) NOT NULL, CHANGE lev lev INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE objectType objectType VARCHAR(20) NOT NULL, CHANGE idResource idResource INT NOT NULL, CHANGE idCategory idCategory INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idAuthor idAuthor VARCHAR(11) NOT NULL, CHANGE version version VARCHAR(8) NOT NULL, CHANGE language language VARCHAR(50) NOT NULL, CHANGE resource resource VARCHAR(255) NOT NULL;
ALTER TABLE learning_report ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE report_name report_name VARCHAR(255) NOT NULL, CHANGE class_name class_name VARCHAR(255) NOT NULL, CHANGE file_name file_name VARCHAR(255) NOT NULL, CHANGE enabled enabled TINYINT(1) NOT NULL;
ALTER TABLE learning_report_filter ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_report id_report INT UNSIGNED NOT NULL, CHANGE author author INT UNSIGNED NOT NULL, CHANGE filter_name filter_name VARCHAR(255) NOT NULL, CHANGE filter_data filter_data LONGTEXT NOT NULL, CHANGE is_public is_public TINYINT(1) NOT NULL, CHANGE views views INT NOT NULL;
ALTER TABLE learning_report_schedule ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_report_filter id_report_filter INT UNSIGNED NOT NULL, CHANGE id_creator id_creator INT UNSIGNED NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE period period VARCHAR(255) NOT NULL;
ALTER TABLE learning_report_schedule_recipient ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_report_schedule id_report_schedule INT UNSIGNED NOT NULL, CHANGE id_user id_user INT UNSIGNED NOT NULL;
CREATE INDEX id_report_schedule_idx ON learning_report_schedule_recipient (id_report_schedule);
CREATE INDEX id_user_idx ON learning_report_schedule_recipient (id_user);
ALTER TABLE learning_reservation_category ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE name name VARCHAR(255) NOT NULL, CHANGE maxSubscription maxSubscription INT NOT NULL;
ALTER TABLE learning_reservation_events ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE idLaboratory idLaboratory INT NOT NULL, CHANGE idCategory idCategory INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE maxUser maxUser INT NOT NULL;
ALTER TABLE learning_reservation_perm ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE event_id event_id INT NOT NULL, CHANGE user_idst user_idst INT NOT NULL, CHANGE perm perm VARCHAR(255) NOT NULL;
CREATE INDEX event_id_idx ON learning_reservation_perm (event_id);
CREATE INDEX user_idst_idx ON learning_reservation_perm (user_idst);
CREATE INDEX perm_idx ON learning_reservation_perm (perm);
ALTER TABLE learning_reservation_subscribed ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idstUser idstUser INT NOT NULL, CHANGE idEvent idEvent INT NOT NULL;
CREATE INDEX idst_user_idx ON learning_reservation_subscribed (idstUser);
CREATE INDEX id_event_idx ON learning_reservation_subscribed (idEvent);
ALTER TABLE learning_scorm_items ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idscorm_organization idscorm_organization INT NOT NULL, CHANGE title title VARCHAR(100) NOT NULL, CHANGE nChild nChild INT NOT NULL, CHANGE nDescendant nDescendant INT NOT NULL, CHANGE adlcp_completionthreshold adlcp_completionthreshold VARCHAR(10) NOT NULL;
ALTER TABLE learning_scorm_items_track ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idscorm_organization idscorm_organization INT NOT NULL, CHANGE idReference idReference INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE nChild nChild INT NOT NULL, CHANGE nChildCompleted nChildCompleted INT NOT NULL, CHANGE nDescendant nDescendant INT NOT NULL, CHANGE nDescendantCompleted nDescendantCompleted INT NOT NULL;
ALTER TABLE learning_scorm_organizations ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE org_identifier org_identifier VARCHAR(255) NOT NULL, CHANGE idscorm_package idscorm_package INT NOT NULL, CHANGE nChild nChild INT NOT NULL, CHANGE nDescendant nDescendant INT NOT NULL;
ALTER TABLE learning_scorm_package ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idpackage idpackage VARCHAR(255) NOT NULL, CHANGE idProg idProg INT NOT NULL, CHANGE path path VARCHAR(255) NOT NULL, CHANGE defaultOrg defaultOrg VARCHAR(255) NOT NULL, CHANGE idUser idUser INT NOT NULL;
ALTER TABLE learning_scorm_resources ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idsco idsco VARCHAR(255) NOT NULL, CHANGE idscorm_package idscorm_package INT NOT NULL;
ALTER TABLE learning_scorm_tracking ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idUser idUser INT NOT NULL, CHANGE idReference idReference INT NOT NULL, CHANGE idscorm_item idscorm_item INT NOT NULL;
ALTER TABLE learning_scorm_tracking_history ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idscorm_tracking idscorm_tracking INT NOT NULL, CHANGE lesson_status lesson_status VARCHAR(24) NOT NULL;
CREATE INDEX idscorm_tracking_idx ON learning_scorm_tracking_history (idscorm_tracking);
CREATE INDEX date_action_idx ON learning_scorm_tracking_history (date_action);
ALTER TABLE learning_statuschangelog ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE status_user status_user TINYINT(1) NOT NULL;
CREATE INDEX when_do_idx ON learning_statuschangelog (when_do);
CREATE INDEX id_user_idx ON learning_statuschangelog (idUser);
CREATE INDEX id_course_idx ON learning_statuschangelog (idCourse);
ALTER TABLE learning_sysforum ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE key1 key1 VARCHAR(255) NOT NULL, CHANGE key2 key2 INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE author author INT NOT NULL, CHANGE attach attach VARCHAR(255) NOT NULL, CHANGE locked locked TINYINT(1) NOT NULL;
ALTER TABLE learning_teacher_profile ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_user id_user INT NOT NULL;
CREATE INDEX id_user_idx ON learning_teacher_profile (id_user);
ALTER TABLE learning_test ADD gradimento INT DEFAULT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE author author INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE point_type point_type TINYINT(1) NOT NULL, CHANGE point_required point_required DOUBLE PRECISION NOT NULL, CHANGE display_type display_type TINYINT(1) NOT NULL, CHANGE order_type order_type TINYINT(1) NOT NULL, CHANGE shuffle_answer shuffle_answer TINYINT(1) NOT NULL, CHANGE question_random_number question_random_number INT NOT NULL, CHANGE save_keep save_keep TINYINT(1) NOT NULL, CHANGE show_only_status show_only_status TINYINT(1) NOT NULL, CHANGE show_score_cat show_score_cat TINYINT(1) NOT NULL, CHANGE show_doanswer show_doanswer TINYINT(1) NOT NULL, CHANGE show_solution show_solution TINYINT(1) NOT NULL, CHANGE time_dependent time_dependent TINYINT(1) NOT NULL, CHANGE time_assigned time_assigned INT NOT NULL, CHANGE penality_test penality_test TINYINT(1) NOT NULL, CHANGE penality_time_test penality_time_test DOUBLE PRECISION NOT NULL, CHANGE penality_quest penality_quest TINYINT(1) NOT NULL, CHANGE penality_time_quest penality_time_quest DOUBLE PRECISION NOT NULL, CHANGE max_attempt max_attempt INT NOT NULL, CHANGE hide_info hide_info TINYINT(1) NOT NULL, CHANGE use_suspension use_suspension TINYINT(1) NOT NULL, CHANGE suspension_num_attempts suspension_num_attempts INT UNSIGNED NOT NULL, CHANGE suspension_num_hours suspension_num_hours INT UNSIGNED NOT NULL, CHANGE suspension_prerequisites suspension_prerequisites TINYINT(1) NOT NULL, CHANGE mandatory_answer mandatory_answer TINYINT(1) NOT NULL, CHANGE score_max score_max INT NOT NULL, CHANGE retain_answers_history retain_answers_history TINYINT(1) NOT NULL;
ALTER TABLE learning_testquest ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idTest idTest INT NOT NULL, CHANGE idCategory idCategory INT NOT NULL, CHANGE type_quest type_quest VARCHAR(255) NOT NULL, CHANGE time_assigned time_assigned INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE page page INT NOT NULL, CHANGE shuffle shuffle TINYINT(1) NOT NULL;
ALTER TABLE learning_testquest_extra ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idQuest idQuest INT NOT NULL, CHANGE idAnswer idAnswer INT NOT NULL;
CREATE INDEX id_quest_idx ON learning_testquest_extra (idQuest);
CREATE INDEX id_answer_idx ON learning_testquest_extra (idAnswer);
ALTER TABLE learning_testquestanswer ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idQuest idQuest INT NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE is_correct is_correct INT NOT NULL, CHANGE score_correct score_correct DOUBLE PRECISION NOT NULL, CHANGE score_incorrect score_incorrect DOUBLE PRECISION NOT NULL;
ALTER TABLE learning_testquestanswer_associate ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idQuest idQuest INT NOT NULL;
ALTER TABLE learning_testtrack ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idUser idUser INT NOT NULL, CHANGE idReference idReference INT NOT NULL, CHANGE idTest idTest INT NOT NULL, CHANGE last_page_seen last_page_seen INT NOT NULL, CHANGE last_page_saved last_page_saved INT NOT NULL, CHANGE number_of_save number_of_save INT NOT NULL, CHANGE number_of_attempt number_of_attempt INT NOT NULL, CHANGE bonus_score bonus_score DOUBLE PRECISION NOT NULL, CHANGE attempts_for_suspension attempts_for_suspension INT UNSIGNED NOT NULL;
ALTER TABLE learning_testtrack_answer ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idTrack idTrack INT NOT NULL, CHANGE idQuest idQuest INT NOT NULL, CHANGE idAnswer idAnswer INT NOT NULL, CHANGE score_assigned score_assigned DOUBLE PRECISION NOT NULL, CHANGE manual_assigned manual_assigned TINYINT(1) NOT NULL, CHANGE user_answer user_answer TINYINT(1) DEFAULT NULL;
CREATE INDEX number_time_idx ON learning_testtrack_answer (number_time);
CREATE INDEX id_track_idx ON learning_testtrack_answer (idTrack);
CREATE INDEX id_quest_idx ON learning_testtrack_answer (idQuest);
CREATE INDEX id_answer_idx ON learning_testtrack_answer (idanswer);
ALTER TABLE learning_testtrack_page ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE page page INT NOT NULL, CHANGE idTrack idTrack INT NOT NULL, CHANGE accumulated accumulated INT NOT NULL;
CREATE INDEX page_idx ON learning_testtrack_page (page);
CREATE INDEX id_track_idx ON learning_testtrack_page (idTrack);
ALTER TABLE learning_testtrack_quest ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idTrack idTrack INT NOT NULL, CHANGE idQuest idQuest INT NOT NULL, CHANGE page page INT NOT NULL;
CREATE INDEX id_track_idx ON learning_testtrack_quest (idTrack);
CREATE INDEX id_quest_idx ON learning_testtrack_quest (idQuest);
ALTER TABLE learning_testtrack_times ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE number_time number_time TINYINT(1) NOT NULL, CHANGE idTrack idTrack INT NOT NULL, CHANGE idReference idReference INT NOT NULL, CHANGE idTest idTest INT NOT NULL, CHANGE score score DOUBLE PRECISION NOT NULL, CHANGE score_status score_status VARCHAR(50) NOT NULL;
CREATE INDEX number_time_idx ON learning_testtrack_times (number_time);
CREATE INDEX id_track_idx ON learning_testtrack_times (idTrack);
CREATE INDEX id_test_idx ON learning_testtrack_times (idTest);
ALTER TABLE learning_time_period ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(255) NOT NULL, CHANGE label label VARCHAR(255) NOT NULL;
ALTER TABLE learning_trackingeneral ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idEnter idEnter INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE idCourse idCourse INT NOT NULL, CHANGE session_id session_id VARCHAR(255) NOT NULL, CHANGE `function` `function` VARCHAR(250) NOT NULL, CHANGE type type VARCHAR(255) NOT NULL, CHANGE ip ip VARCHAR(30) NOT NULL;
ALTER TABLE learning_tracksession ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE idCourse idCourse INT NOT NULL, CHANGE idUser idUser INT NOT NULL, CHANGE session_id session_id VARCHAR(255) NOT NULL, CHANGE numOp numOp INT NOT NULL, CHANGE lastFunction lastFunction VARCHAR(50) NOT NULL, CHANGE lastOp lastOp VARCHAR(5) NOT NULL, CHANGE ip_address ip_address VARCHAR(40) NOT NULL, CHANGE active active TINYINT(1) NOT NULL;
ALTER TABLE learning_transaction ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_user id_user INT NOT NULL, CHANGE price price INT NOT NULL, CHANGE payment_status payment_status TINYINT(1) NOT NULL, CHANGE course_status course_status TINYINT(1) NOT NULL, CHANGE method method VARCHAR(255) NOT NULL;
ALTER TABLE learning_transaction_info ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE id_transaction id_transaction INT NOT NULL, CHANGE id_course id_course INT NOT NULL, CHANGE id_date id_date INT NOT NULL;
CREATE INDEX id_transaction_idx ON learning_transaction_info (id_transaction);
CREATE INDEX id_course_idx ON learning_transaction_info (id_course);
CREATE INDEX id_date_idx ON learning_transaction_info (id_date);
ALTER TABLE learning_webpages ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE title title VARCHAR(200) NOT NULL, CHANGE language language VARCHAR(255) NOT NULL, CHANGE sequence sequence INT NOT NULL, CHANGE publish publish TINYINT(1) NOT NULL, CHANGE in_home in_home TINYINT(1) NOT NULL;
ALTER TABLE learning_wiki_course ADD id BIGINT AUTO_INCREMENT PRIMARY KEY NOT NULL, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL ON UPDATE CURRENT_TIMESTAMP, CHANGE course_id course_id INT NOT NULL, CHANGE wiki_id wiki_id INT NOT NULL, CHANGE is_owner is_owner TINYINT(1) NOT NULL;
CREATE INDEX course_id_idx ON learning_wiki_course (course_id);
CREATE INDEX wiki_id_idx ON learning_wiki_course (wiki_id);
UPDATE `core_reg_setting` SET `value` = "-" WHERE `region_id` = "england" AND `val_name` = "date_sep";
INSERT INTO `core_menu` ( `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`) VALUES('_MAIL_CONFIG', '', '1', TRUE, TRUE, 52, NULL, 'framework');
INSERT INTO `core_menu_under` (`idUnder`,`idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path` ) VALUES((select max(idMenu) FROM core_menu where name= '_MAIL_CONFIG'), (select max(idMenu) FROM core_menu where name= '_MAIL_CONFIG') ,'mailconfig','_MAIL_CONFIG',NULL,'view','framework',1,NULL,NULL,'adm/mailconfig/show');
INSERT INTO `core_menu` (`name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform` ) VALUES('_DOMAIN_CONFIG', '', '1', TRUE, TRUE, 52, NULL, 'framework');
INSERT INTO `core_menu_under` (`idUnder`,`idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path` ) VALUES((select max(idMenu) FROM core_menu where name= '_DOMAIN_CONFIG'),(select max(idMenu) FROM core_menu where name= '_DOMAIN_CONFIG'), 'domainconfig','_DOMAIN_CONFIG',NULL,'view','framework',1,NULL,NULL,'adm/domainconfig/show');

        DROP PROCEDURE IF EXISTS `convertcollation`;
        CREATE PROCEDURE convertcollation()
        BEGIN
          DECLARE done INT DEFAULT FALSE;
          DECLARE tblx CHAR(255);
          DECLARE cur1 CURSOR FOR 
          SELECT CONCAT("ALTER TABLE `", tbl.TABLE_SCHEMA, "`.`", tbl.TABLE_NAME, "` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" ) as tblname
            FROM
                information_schema.TABLES tbl 
            WHERE
                tbl.TABLE_SCHEMA = DATABASE() 
                AND tbl.TABLE_NAME != "core_migration_versions" ;
        
          DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
        
          OPEN cur1;
        
          read_loop: LOOP
            FETCH cur1 INTO tblx;
        
            IF done THEN
              LEAVE read_loop;
            END IF;
        SET @stmt = tblx;
            PREPARE convertStatement FROM @stmt;
            EXECUTE convertStatement;
            DEALLOCATE PREPARE convertStatement;
        
          END LOOP;
        
          CLOSE cur1;
        
        END;
        
        CALL convertcollation();
        DROP PROCEDURE IF EXISTS `convertcollation`;
SET FOREIGN_KEY_CHECKS=1;

-- Version Formalms\Migrations\Version20230518000005
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
DROP TABLE IF EXISTS `core_db_upgrades`;
UPDATE `core_event_consumer` SET `consumer_class`= "Tangerine365SettingNotifier" WHERE `idConsumer` = 5;
UPDATE `core_event_consumer` SET `consumer_class`= "Tangerine365OrgchartNotifier" WHERE `idConsumer` = 3;
UPDATE `core_event_consumer` SET `consumer_class`= "Tangerine365CourseNotifier" WHERE `idConsumer` = 2;
UPDATE `core_event_consumer` SET `consumer_class`= "Tangerine365UserNotifier" WHERE `idConsumer` = 1;
SET FOREIGN_KEY_CHECKS=1;

-- Version Formalms\Migrations\Version20230726000006
SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
DROP TABLE IF EXISTS `learning_certificate_meta`;
DROP TABLE IF EXISTS `learning_certificate_meta_assign`;
DROP TABLE IF EXISTS `learning_certificate_meta_course`;
ALTER TABLE `core_deleted_user` CHANGE lastenter lastenter DATETIME DEFAULT NULL, CHANGE pwd_expire_at pwd_expire_at DATETIME DEFAULT NULL, CHANGE register_date register_date DATETIME DEFAULT NULL, CHANGE deletion_date deletion_date DATETIME DEFAULT NULL;
UPDATE `core_deleted_user` SET `lastenter` = NULL WHERE `lastenter` = "0000-00-00 00:00:00";
UPDATE `core_deleted_user` SET `pwd_expire_at` = NULL WHERE `pwd_expire_at` = "0000-00-00 00:00:00";
UPDATE `core_deleted_user` SET `register_date` = NULL WHERE `register_date` = "0000-00-00 00:00:00";
UPDATE `core_deleted_user` SET `deletion_date` = NULL WHERE `deletion_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_event_property` CHANGE property_date property_date DATE DEFAULT NULL;
UPDATE `core_event_property` SET `property_date` = NULL WHERE `property_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_lang_translation` CHANGE save_date save_date DATETIME DEFAULT NULL;
UPDATE `core_lang_translation` SET `save_date` = NULL WHERE `save_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_message` CHANGE posted posted DATETIME DEFAULT NULL;
UPDATE `core_message` SET `posted` = NULL WHERE `posted` = "0000-00-00 00:00:00";
ALTER TABLE `core_newsletter` CHANGE stime stime DATETIME DEFAULT NULL;
UPDATE `core_newsletter` SET `stime` = NULL WHERE `stime` = "0000-00-00 00:00:00";
ALTER TABLE `core_newsletter_sendto` CHANGE stime stime DATETIME DEFAULT NULL;
UPDATE `core_newsletter_sendto` SET `stime` = NULL WHERE `stime` = "0000-00-00 00:00:00";
ALTER TABLE `core_password_history` CHANGE pwd_date pwd_date DATETIME DEFAULT NULL;
UPDATE `core_password_history` SET `pwd_date` = NULL WHERE `pwd_date` = "0000-00-00 00:00:00";
UPDATE `core_privacypolicy` SET `lastedit_date` = NULL WHERE `lastedit_date` = "0000-00-00 00:00:00";
UPDATE `core_privacypolicy` SET `validity_date` = NULL WHERE `validity_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_pwd_recover` CHANGE request_date request_date DATETIME DEFAULT NULL;
UPDATE `core_pwd_recover` SET `request_date` = NULL WHERE `request_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_rest_authentication` CHANGE generation_date generation_date DATETIME DEFAULT NULL, CHANGE `expiry_date` `expiry_date` DATETIME DEFAULT NULL;
UPDATE `core_rest_authentication` SET `generation_date` = NULL WHERE `generation_date` = "0000-00-00 00:00:00";
UPDATE `core_rest_authentication` SET `expiry_date` = NULL WHERE `expiry_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_revision` CHANGE rev_date rev_date DATETIME DEFAULT NULL;
UPDATE `core_revision` SET `rev_date` = NULL WHERE `rev_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_rules` CHANGE creation_date creation_date DATETIME DEFAULT NULL;
UPDATE `core_rules` SET `creation_date` = NULL WHERE `creation_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_rules_log` CHANGE log_time log_time DATETIME DEFAULT NULL;
UPDATE `core_rules_log` SET `log_time` = NULL WHERE `log_time` = "0000-00-00 00:00:00";
ALTER TABLE `core_transaction` CHANGE date_creation date_creation DATETIME DEFAULT NULL, CHANGE date_activated date_activated DATETIME DEFAULT NULL;
UPDATE `core_transaction` SET `date_creation` = NULL WHERE `date_creation` = "0000-00-00 00:00:00";
UPDATE `core_transaction` SET `date_activated` = NULL WHERE `date_activated` = "0000-00-00 00:00:00";
ALTER TABLE `core_user` CHANGE pwd_expire_at pwd_expire_at DATETIME DEFAULT NULL, CHANGE register_date register_date DATETIME DEFAULT NULL;
UPDATE `core_user` SET `pwd_expire_at` = NULL WHERE `pwd_expire_at` = "0000-00-00 00:00:00";
UPDATE `core_user` SET `register_date` = NULL WHERE `register_date` = "0000-00-00 00:00:00";
UPDATE `core_user` SET `lastenter` = NULL WHERE `lastenter` = "0000-00-00 00:00:00";
ALTER TABLE `core_user_file` CHANGE uldate uldate DATETIME DEFAULT NULL;
UPDATE `core_user_file` SET `uldate` = NULL WHERE `uldate` = "0000-00-00 00:00:00";
ALTER TABLE `core_user_log_attempt` CHANGE attempt_at attempt_at DATETIME DEFAULT NULL;
UPDATE `core_user_log_attempt` SET `attempt_at` = NULL WHERE `attempt_at` = "0000-00-00 00:00:00";
ALTER TABLE `core_user_profileview` CHANGE date_view date_view DATETIME DEFAULT NULL;
UPDATE `core_user_profileview` SET `date_view` = NULL WHERE `date_view` = "0000-00-00 00:00:00";
ALTER TABLE `core_user_temp` CHANGE request_on request_on DATETIME DEFAULT NULL;
UPDATE `core_user_temp` SET `request_on` = NULL WHERE `request_on` = "0000-00-00 00:00:00";
ALTER TABLE `core_wiki` CHANGE creation_date creation_date DATETIME DEFAULT NULL;
UPDATE `core_wiki` SET `creation_date` = NULL WHERE `creation_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_wiki_page_info` CHANGE last_update last_update DATETIME DEFAULT NULL;
UPDATE `core_wiki_page_info` SET `last_update` = NULL WHERE `last_update` = "0000-00-00 00:00:00";
ALTER TABLE `core_wiki_revision` CHANGE rev_date rev_date DATETIME DEFAULT NULL;
UPDATE `core_wiki_revision` SET `rev_date` = NULL WHERE `rev_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_advice` CHANGE posted posted DATETIME DEFAULT NULL;
UPDATE `learning_advice` SET `posted` = NULL WHERE `posted` = "0000-00-00 00:00:00";
ALTER TABLE `learning_certificate_assign` CHANGE on_date on_date DATETIME DEFAULT NULL;
UPDATE `learning_certificate_assign` SET `on_date` = NULL WHERE `on_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_classroom_calendar` CHANGE `start_date` `start_date` DATETIME DEFAULT NULL, CHANGE `end_date` `end_date` DATETIME DEFAULT NULL;
UPDATE `learning_classroom_calendar` SET `start_date` = NULL WHERE `start_date` = "0000-00-00 00:00:00";
UPDATE `learning_classroom_calendar` SET `end_date` = NULL WHERE `end_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_comment_ajax` CHANGE posted_on posted_on DATETIME DEFAULT NULL;
UPDATE `learning_comment_ajax` SET `posted_on` = NULL WHERE `posted_on` = "0000-00-00 00:00:00";
ALTER TABLE `learning_commontrack` CHANGE `dateAttempt` `dateAttempt` DATETIME DEFAULT NULL, CHANGE `firstAttempt` `firstAttempt` DATETIME DEFAULT NULL;
UPDATE `learning_commontrack` SET `dateAttempt` = NULL WHERE `dateAttempt` = "0000-00-00 00:00:00";
UPDATE `learning_commontrack` SET `firstAttempt` = NULL WHERE `firstAttempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_communication` CHANGE publish_date publish_date DATE DEFAULT NULL;
UPDATE `learning_communication` SET `publish_date` = NULL WHERE `publish_date` = "0000-00-00";
ALTER TABLE `learning_communication_track` CHANGE `dateAttempt` `dateAttempt` DATETIME DEFAULT NULL, CHANGE `firstAttempt` `firstAttempt` DATETIME DEFAULT NULL;
UPDATE `learning_communication_track` SET `dateAttempt` = NULL WHERE `dateAttempt` = "0000-00-00 00:00:00";
UPDATE `learning_communication_track` SET `firstAttempt` = NULL WHERE `firstAttempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_competence_track` CHANGE date_assignment date_assignment DATETIME DEFAULT NULL;
UPDATE `learning_competence_track` SET `date_assignment` = NULL WHERE `date_assignment` = "0000-00-00 00:00:00";
ALTER TABLE `learning_competence_user` CHANGE last_assign_date last_assign_date DATETIME DEFAULT NULL;
UPDATE `learning_competence_user` SET `last_assign_date` = NULL WHERE `last_assign_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course` CHANGE `date_begin` `date_begin` DATE DEFAULT NULL, CHANGE `date_end` `date_end` DATE DEFAULT NULL, CHANGE `create_date` `create_date` DATETIME DEFAULT NULL;
UPDATE `learning_course` SET `date_begin` = NULL WHERE `date_begin` = "0000-00-00";
UPDATE `learning_course` SET `date_end` = NULL WHERE `date_end` = "0000-00-00";
UPDATE `learning_course` SET `create_date` = NULL WHERE `create_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_coursepath_user` CHANGE `date_assign` `date_assign` DATETIME DEFAULT NULL;
UPDATE `learning_coursepath_user` SET `date_assign` = NULL WHERE `date_assign` = "0000-00-00 00:00:00";
ALTER TABLE `learning_coursereport_score` CHANGE `date_attempt` `date_attempt` DATETIME DEFAULT NULL;
UPDATE `learning_coursereport_score` SET `date_attempt` = NULL WHERE `date_attempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_date` CHANGE `sub_start_date` `sub_start_date` DATETIME DEFAULT NULL, CHANGE `sub_end_date` `sub_end_date` DATETIME DEFAULT NULL, CHANGE `unsubscribe_date_limit` `unsubscribe_date_limit` DATETIME DEFAULT NULL;
UPDATE `learning_course_date` SET `sub_start_date` = NULL WHERE `sub_start_date` = "0000-00-00 00:00:00";
UPDATE `learning_course_date` SET `sub_end_date` = NULL WHERE `sub_end_date` = "0000-00-00 00:00:00";
UPDATE `learning_course_date` SET `unsubscribe_date_limit` = NULL WHERE `unsubscribe_date_limit` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_date_day` CHANGE `date_begin` `date_begin` DATETIME DEFAULT NULL, CHANGE `date_end` `date_end` DATETIME DEFAULT NULL, CHANGE `pause_begin` `pause_begin` DATETIME DEFAULT NULL, CHANGE `pause_end` `pause_end` DATETIME DEFAULT NULL;
UPDATE `learning_course_date_day` SET `date_begin` = NULL WHERE `date_begin` = "0000-00-00 00:00:00";
UPDATE `learning_course_date_day` SET `date_end` = NULL WHERE `date_end` = "0000-00-00 00:00:00";
UPDATE `learning_course_date_day` SET `pause_begin` = NULL WHERE `pause_begin` = "0000-00-00 00:00:00";
UPDATE `learning_course_date_day` SET `pause_end` = NULL WHERE `pause_end` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_date_presence` CHANGE `day` `day` DATE DEFAULT NULL;
UPDATE `learning_course_date_presence` SET `day` = NULL WHERE `day` = "0000-00-00";
ALTER TABLE `learning_course_date_user` CHANGE `date_subscription` `date_subscription` DATETIME DEFAULT NULL, CHANGE `date_complete` `date_complete` DATETIME DEFAULT NULL;
UPDATE `learning_course_date_user` SET `date_subscription` = NULL WHERE `date_subscription` = "0000-00-00 00:00:00";
UPDATE `learning_course_date_user` SET `date_complete` = NULL WHERE `date_complete` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_editions` CHANGE `date_begin` `date_begin` DATE DEFAULT NULL, CHANGE `date_end` `date_end` DATETIME DEFAULT NULL, CHANGE `sub_date_begin` `sub_date_begin` DATE DEFAULT NULL, CHANGE `sub_date_end` `sub_date_end` DATE DEFAULT NULL;
UPDATE `learning_course_editions` SET `date_begin` = NULL WHERE `date_begin` = "0000-00-00";
UPDATE `learning_course_editions` SET `date_end` = NULL WHERE `date_end` = "0000-00-00 00:00:00";
UPDATE `learning_course_editions` SET `sub_date_begin` = NULL WHERE `sub_date_begin` = "0000-00-00";
UPDATE `learning_course_editions` SET `sub_date_end` = NULL WHERE `sub_date_end` = "0000-00-00";
ALTER TABLE `learning_course_editions_user` CHANGE `date_subscription` `date_subscription` DATETIME DEFAULT NULL, CHANGE `date_complete` `date_complete` DATETIME DEFAULT NULL;
UPDATE `learning_course_editions_user` SET `date_subscription` = NULL WHERE `date_subscription` = "0000-00-00 00:00:00";
UPDATE `learning_course_editions_user` SET `date_complete` = NULL WHERE `date_complete` = "0000-00-00 00:00:00";
ALTER TABLE `learning_forummessage` CHANGE `posted` `posted` DATETIME DEFAULT NULL, CHANGE `modified_by_on` `modified_by_on` DATETIME DEFAULT NULL;
UPDATE `learning_forummessage` SET `posted` = NULL WHERE `posted` = "0000-00-00 00:00:00";
UPDATE `learning_forummessage` SET `modified_by_on` = NULL WHERE `modified_by_on` = "0000-00-00 00:00:00";
ALTER TABLE `learning_forumthread` CHANGE `posted` `posted` DATETIME DEFAULT NULL;
UPDATE `learning_forumthread` SET `posted` = NULL WHERE `posted` = "0000-00-00 00:00:00";
ALTER TABLE `learning_forum_timing` CHANGE `last_access` `last_access` DATETIME DEFAULT NULL;
UPDATE `learning_forum_timing` SET `last_access` = NULL WHERE `last_access` = "0000-00-00 00:00:00";
ALTER TABLE `learning_games` CHANGE `start_date` `start_date` DATE DEFAULT NULL, CHANGE `end_date` `end_date` DATE DEFAULT NULL;
UPDATE `learning_games` SET `start_date` = NULL WHERE `start_date` = "0000-00-00";
UPDATE `learning_games` SET `end_date` = NULL WHERE `end_date` = "0000-00-00";
ALTER TABLE `learning_games_track` CHANGE `dateAttempt` `dateAttempt` DATETIME DEFAULT NULL, CHANGE `firstAttempt` `firstAttempt` DATETIME DEFAULT NULL;
UPDATE `learning_games_track` SET `dateAttempt` = NULL WHERE `dateAttempt` = "0000-00-00 00:00:00";
UPDATE `learning_games_track` SET `firstAttempt` = NULL WHERE `firstAttempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_homerepo` CHANGE `dateInsert` `dateInsert` DATETIME DEFAULT NULL;
UPDATE `learning_homerepo` SET `dateInsert` = NULL WHERE `dateInsert` = "0000-00-00 00:00:00";
ALTER TABLE `learning_instmsg` CHANGE `data` `data` DATETIME DEFAULT NULL;
UPDATE `learning_instmsg` SET `data` = NULL WHERE `data` = "0000-00-00 00:00:00";
ALTER TABLE `learning_light_repo_files` CHANGE `post_date` `post_date` DATETIME DEFAULT NULL;
UPDATE `learning_light_repo_files` SET `post_date` = NULL WHERE `post_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_light_repo_user` CHANGE `last_enter` `last_enter` DATETIME DEFAULT NULL;
UPDATE `learning_light_repo_user` SET `last_enter` = NULL WHERE `last_enter` = "0000-00-00 00:00:00";
ALTER TABLE `learning_news_internal` CHANGE `publish_date` `publish_date` DATETIME DEFAULT NULL;
UPDATE `learning_news_internal` SET `publish_date` = NULL WHERE `publish_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_notes` CHANGE `data` `data` DATETIME DEFAULT NULL;
UPDATE `learning_notes` SET `data` = NULL WHERE `data` = "0000-00-00 00:00:00";
ALTER TABLE `learning_organization` CHANGE `dateInsert` `dateInsert` DATETIME DEFAULT NULL;
UPDATE `learning_organization` SET `dateInsert` = NULL WHERE `dateInsert` = "0000-00-00 00:00:00";
ALTER TABLE `learning_polltrack` CHANGE `date_attempt` `date_attempt` DATETIME DEFAULT NULL;
UPDATE `learning_polltrack` SET `date_attempt` = NULL WHERE `date_attempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_prj_news` CHANGE `ndate` `ndate` DATE DEFAULT NULL;
UPDATE `learning_prj_news` SET `ndate` = NULL WHERE `ndate` = "0000-00-00";
ALTER TABLE `learning_repo` CHANGE `dateInsert` `dateInsert` DATETIME DEFAULT NULL;
UPDATE `learning_repo` SET `dateInsert` = NULL WHERE `dateInsert` = "0000-00-00 00:00:00";
ALTER TABLE `learning_report_filter` CHANGE `creation_date` `creation_date` DATETIME DEFAULT NULL;
UPDATE `learning_report_filter` SET `creation_date` = NULL WHERE `creation_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_report_schedule` CHANGE `creation_date` `creation_date` DATETIME DEFAULT NULL;
UPDATE `learning_report_schedule` SET `creation_date` = NULL WHERE `creation_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_reservation_events` CHANGE `date` `date` DATE DEFAULT NULL, CHANGE `deadLine` `deadLine` DATE DEFAULT NULL;
UPDATE `learning_reservation_events` SET `date` = NULL WHERE `date` = "0000-00-00";
UPDATE `learning_reservation_events` SET `deadLine` = NULL WHERE `deadLine` = "0000-00-00";
ALTER TABLE `learning_scorm_tracking_history` CHANGE `date_action` `date_action` DATETIME DEFAULT NULL;
UPDATE `learning_scorm_tracking_history` SET `date_action` = NULL WHERE `date_action` = "0000-00-00 00:00:00";
ALTER TABLE `learning_statuschangelog` CHANGE `when_do` `when_do` DATETIME DEFAULT NULL;
UPDATE `learning_statuschangelog` SET `when_do` = NULL WHERE `when_do` = "0000-00-00 00:00:00";
ALTER TABLE `learning_sysforum` CHANGE `posted` `posted` DATETIME DEFAULT NULL;
UPDATE `learning_sysforum` SET `posted` = NULL WHERE `posted` = "0000-00-00 00:00:00";
ALTER TABLE `learning_testtrack` CHANGE `date_attempt` `date_attempt` DATETIME DEFAULT NULL, CHANGE `date_end_attempt` `date_end_attempt` DATETIME DEFAULT NULL;
UPDATE `learning_testtrack` SET `date_attempt` = NULL WHERE `date_attempt` = "0000-00-00 00:00:00";
UPDATE `learning_testtrack` SET `date_end_attempt` = NULL WHERE `date_end_attempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_testtrack_times` CHANGE `date_attempt` `date_attempt` DATETIME DEFAULT NULL;
UPDATE `learning_testtrack_times` SET `date_attempt` = NULL WHERE `date_attempt` = "0000-00-00 00:00:00";
ALTER TABLE `learning_time_period` CHANGE `start_date` `start_date` DATE DEFAULT NULL, CHANGE `end_date` `end_date` DATE DEFAULT NULL;
UPDATE `learning_time_period` SET `start_date` = NULL WHERE `start_date` = "0000-00-00";
UPDATE `learning_time_period` SET `end_date` = NULL WHERE `end_date` = "0000-00-00";
ALTER TABLE `learning_trackingeneral` CHANGE `timeof` `timeof` DATETIME DEFAULT NULL;
UPDATE `learning_trackingeneral` SET `timeof` = NULL WHERE `timeof` = "0000-00-00 00:00:00";
ALTER TABLE `learning_tracksession` CHANGE `enterTime` `enterTime` DATETIME DEFAULT NULL, CHANGE `lastTime` `lastTime` DATETIME DEFAULT NULL;
UPDATE `learning_tracksession` SET `enterTime` = NULL WHERE `enterTime` = "0000-00-00 00:00:00";
UPDATE `learning_tracksession` SET `lastTime` = NULL WHERE `lastTime` = "0000-00-00 00:00:00";
ALTER TABLE `learning_transaction` CHANGE `date` `date` DATETIME DEFAULT NULL, CHANGE `date_confirm` `date_confirm` DATETIME DEFAULT NULL;
UPDATE `learning_transaction` SET `date` = NULL WHERE `date` = "0000-00-00 00:00:00";
UPDATE `learning_transaction` SET `date_confirm` = NULL WHERE `date_confirm` = "0000-00-00 00:00:00";
ALTER TABLE `dashboard_layouts` CHANGE `created_at` `created_at` DATETIME DEFAULT NULL;
UPDATE `dashboard_layouts` SET `created_at` = CURRENT_TIMESTAMP WHERE `created_at` = "0000-00-00 00:00:00";
ALTER TABLE `dashboard_block_config` CHANGE `created_at` `created_at` DATETIME DEFAULT NULL;
UPDATE `dashboard_block_config` SET `created_at` = CURRENT_TIMESTAMP WHERE `created_at` = "0000-00-00 00:00:00";
ALTER TABLE `dashboard_blocks` CHANGE `created_at` `created_at` DATETIME DEFAULT NULL;
UPDATE `dashboard_blocks` SET `created_at` = CURRENT_TIMESTAMP WHERE `created_at` = "0000-00-00 00:00:00";
SET FOREIGN_KEY_CHECKS=1;

-- Version Formalms\Migrations\Version20231013000007
ALTER TABLE core_privacypolicy CHANGE lastedit_date lastedit_date DATETIME DEFAULT NULL, CHANGE validity_date validity_date DATETIME DEFAULT NULL;
ALTER TABLE core_privacypolicy_user CHANGE accept_date accept_date DATETIME DEFAULT NULL;
ALTER TABLE dashboard_block_config CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL;
ALTER TABLE dashboard_blocks CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL;
ALTER TABLE dashboard_layouts CHANGE created_at created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL;
ALTER TABLE learning_communication_category_lang CHANGE description description MEDIUMTEXT DEFAULT NULL;
ALTER TABLE learning_organization_access CHANGE kind kind ENUM('user', 'group');
ALTER TABLE learning_testtrack_times CHANGE date_begin date_begin DATETIME DEFAULT NULL, CHANGE date_end date_end DATETIME DEFAULT NULL;
SET @dbname = DATABASE();
        SET @column = "calendarId";
        SET @table = "learning_course_editions";
        
        SET @preparedStatement = (SELECT IF(
          (
            SELECT count(*) FROM information_schema.COLUMNS 
          WHERE table_schema = @dbname AND table_name = @table
            AND column_name = @column
          ) <= 0,
          "ALTER TABLE `learning_course_editions`
                ADD `calendarId` VARCHAR(255) NOT NULL",
          "SELECT 1"
            )
        );
        PREPARE createColumnIfNotExists FROM @preparedStatement;
        EXECUTE createColumnIfNotExists;
        DEALLOCATE PREPARE createColumnIfNotExists;;
ALTER TABLE `learning_organization` CHANGE `publish_from` `publish_from` DATETIME DEFAULT NULL, CHANGE `publish_to` `publish_to` DATETIME DEFAULT NULL;
UPDATE `learning_organization` SET `publish_from` = NULL WHERE `publish_from` = "0000-00-00 00:00:00";
UPDATE `learning_organization` SET `publish_to` = NULL WHERE `publish_to` = "0000-00-00 00:00:00";
ALTER TABLE `core_rest_authentication` CHANGE last_enter_date last_enter_date DATETIME DEFAULT NULL;
UPDATE `core_rest_authentication` SET `last_enter_date` = NULL WHERE `last_enter_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_commontrack` CHANGE `last_complete` `last_complete` DATETIME DEFAULT NULL, CHANGE `first_complete` `first_complete` DATETIME DEFAULT NULL;
UPDATE `learning_commontrack` SET `last_complete` = NULL WHERE `last_complete` = "0000-00-00 00:00:00";
UPDATE `learning_commontrack` SET `first_complete` = NULL WHERE `first_complete` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course` CHANGE `sub_start_date` `sub_start_date` DATE DEFAULT NULL, CHANGE `sub_end_date` `sub_end_date` DATE DEFAULT NULL, CHANGE `unsubscribe_date_limit` `unsubscribe_date_limit` DATETIME DEFAULT NULL;
UPDATE `learning_course` SET `sub_start_date` = NULL WHERE `sub_start_date` = "0000-00-00";
UPDATE `learning_course` SET `sub_end_date` = NULL WHERE `sub_end_date` = "0000-00-00";
UPDATE `learning_course` SET `unsubscribe_date_limit` = NULL WHERE `unsubscribe_date_limit` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_date_user` CHANGE `requesting_unsubscribe_date` `requesting_unsubscribe_date` DATETIME DEFAULT NULL, CHANGE `date_complete` `date_complete` DATETIME DEFAULT NULL;
UPDATE `learning_course_date_user` SET `requesting_unsubscribe_date` = NULL WHERE `requesting_unsubscribe_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_course_editions_user` CHANGE `requesting_unsubscribe_date` `requesting_unsubscribe_date` DATETIME DEFAULT NULL, CHANGE `date_complete` `date_complete` DATETIME DEFAULT NULL;
UPDATE `learning_course_editions_user` SET `requesting_unsubscribe_date` = NULL WHERE `requesting_unsubscribe_date` = "0000-00-00 00:00:00";
ALTER TABLE `learning_report_schedule` CHANGE `last_execution` `last_execution` DATETIME DEFAULT NULL;
UPDATE `learning_report_schedule` SET `last_execution` = NULL WHERE `last_execution` = "0000-00-00 00:00:00";
ALTER TABLE `learning_testtrack` CHANGE `date_attempt_mod` `date_attempt_mod` DATETIME DEFAULT NULL, CHANGE `suspended_until` `suspended_until` DATETIME DEFAULT NULL;
UPDATE `learning_testtrack` SET `date_attempt_mod` = NULL WHERE `date_attempt_mod` = "0000-00-00 00:00:00";
UPDATE `learning_testtrack` SET `suspended_until` = NULL WHERE `suspended_until` = "0000-00-00 00:00:00";
ALTER TABLE `learning_testtrack_times` CHANGE `date_begin` `date_begin` DATETIME DEFAULT NULL, CHANGE `date_end` `date_end` DATETIME DEFAULT NULL;
UPDATE `learning_testtrack_times` SET `date_begin` = NULL WHERE `date_begin` = "0000-00-00 00:00:00";
UPDATE `learning_testtrack_times` SET `date_end` = NULL WHERE `date_end` = "0000-00-00 00:00:00";
ALTER TABLE `conference_rules_user` CHANGE banned_until banned_until DATETIME DEFAULT NULL;
UPDATE `conference_rules_user` SET `banned_until` = NULL WHERE `banned_until` = "0000-00-00 00:00:00";
ALTER TABLE `core_calendar` CHANGE `create_date` `create_date` DATE DEFAULT NULL, CHANGE `start_date` `start_date` DATE DEFAULT NULL, CHANGE `end_date` `end_date` DATETIME DEFAULT NULL;
UPDATE `core_calendar` SET `create_date` = NULL WHERE `create_date` = "0000-00-00";
UPDATE `core_calendar` SET `start_date` = NULL WHERE `start_date` = "0000-00-00";
UPDATE `core_calendar` SET `end_date` = NULL WHERE `end_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_privacypolicy_user` CHANGE accept_date accept_date DATETIME DEFAULT NULL;
UPDATE `core_privacypolicy_user` SET `accept_date` = NULL WHERE `accept_date` = "0000-00-00 00:00:00";
ALTER TABLE `core_task` CHANGE last_execution last_execution DATETIME DEFAULT NULL;
UPDATE `core_task` SET `last_execution` = NULL WHERE `last_execution` = "0000-00-00 00:00:00";
ALTER TABLE `learning_scorm_tracking` CHANGE `first_access` `first_access` DATETIME DEFAULT NULL, CHANGE `last_access` `last_access` DATETIME DEFAULT NULL;
UPDATE `learning_scorm_tracking` SET `first_access` = NULL WHERE `first_access` = "0000-00-00 00:00:00";
UPDATE `learning_scorm_tracking` SET `last_access` = NULL WHERE `last_access` = "0000-00-00 00:00:00";
ALTER TABLE `learning_testtrack_page` CHANGE `display_from` `display_from` DATETIME DEFAULT NULL, CHANGE `display_to` `display_to` DATETIME DEFAULT NULL;
UPDATE `learning_testtrack_page` SET `display_from` = NULL WHERE `display_from` = "0000-00-00 00:00:00";
UPDATE `learning_testtrack_page` SET `display_to` = NULL WHERE `display_to` = "0000-00-00 00:00:00";

-- Version Formalms\Migrations\Version20231023000008
DELETE FROM `core_hteditor` WHERE `core_hteditor`.`hteditor` = 'yui';

-- Version Formalms\Migrations\Version20231024000009
UPDATE `core_connector` SET `file` = 'connector.formaadmin.php', `type` = 'forma-admin', `class` = 'Tangerine365ConnectorFormaAdmin' WHERE `file` = 'connector.doceboadmin.php' ;
UPDATE `core_connector` SET `file` = 'connector.formacourses.php', `type` = 'forma-courses', `class` = 'Tangerine365ConnectorFormaCourses' WHERE `file` = 'connector.docebocourses.php' ;
UPDATE `core_connector` SET `file` = 'connector.formacourseuser.php', `type` = 'forma-courseuser', `class` = 'Tangerine365ConnectorFormaCourseUser' WHERE `file` = 'connector.docebocourseuser.php' ;
UPDATE `core_connector` SET `file` = 'connector.formaorgchart.php', `type` = 'forma-orgchart', `class` = 'Tangerine365ConnectorFormaOrgChart' WHERE `file` = 'connector.doceboorgchart.php' ;
UPDATE `core_connector` SET `file` = 'connector.formausers.php', `type` = 'forma-users', `class` = 'Tangerine365ConnectorFormaUsers' WHERE `file` = 'connector.docebousers.php' ;
