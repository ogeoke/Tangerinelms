-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Feb 23, 2024 at 02:24 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.1.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `enterprise`
--

-- --------------------------------------------------------

--
-- Table structure for table `core_menu`
--

CREATE TABLE `core_menu` (
  `idMenu` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `image` varchar(255) NOT NULL,
  `sequence` int(11) NOT NULL,
  `is_active` enum('true','false') NOT NULL DEFAULT 'true',
  `collapse` enum('true','false') NOT NULL DEFAULT 'true',
  `idParent` int(11) DEFAULT NULL,
  `idPlugin` int(11) DEFAULT NULL,
  `of_platform` varchar(255) NOT NULL DEFAULT 'framework',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `core_menu`
--

INSERT INTO `core_menu` (`idMenu`, `name`, `image`, `sequence`, `is_active`, `collapse`, `idParent`, `idPlugin`, `of_platform`, `created_at`, `updated_at`) VALUES
(1, '_USER_MANAGMENT', '<i class=\"fa fa-users fa-fw\"></i>', 1, 'true', 'true', NULL, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(2, '_FIRST_LINE_lms', ' <i class=\"fa fa-graduation-cap\" aria-hidden=\"true\"></i>', 2, 'true', 'true', NULL, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(3, '_CONTENTS', '<i class=\"fa fa-clipboard fa-fw\"></i>', 3, 'true', 'true', NULL, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(4, '_REPORT', '<i class=\"fa fa-bar-chart-o fa-fw\"></i>', 4, 'true', 'true', NULL, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(5, '_CONFIGURATION', '<i class=\"fa fa-cogs fa-fw\"></i>', 5, 'true', 'true', NULL, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(11, '_LISTUSER', '', 1, 'true', 'true', 1, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(12, '_MANAGE_GROUPS', '', 2, 'true', 'true', 1, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(13, '_COMPETENCES', '', 3, 'true', 'true', 1, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(14, '_FUNCTIONAL_ROLE', '', 4, 'true', 'true', 1, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(15, '_ADMINISTRATORS', '', 5, 'true', 'true', 1, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(21, '_COURSES', '', 1, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(22, '_LOCATION', '', 2, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(23, '_CONTEST', '', 3, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(24, '_MAN_CERTIFICATE', '', 4, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(25, '_MANAGEMENT_RESERVATION', '', 5, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(26, '_CONTENT_LIBRARY', '', 6, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(27, '_ENROLLRULES', '', 7, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(28, '_TRANSACTION', '', 8, 'true', 'true', 2, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(31, '_WEBPAGES', '', 1, 'true', 'true', 3, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(33, '_NEWS_INTERNAL', '', 3, 'true', 'true', 3, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(34, '_MANAGEMENT_COMMUNICATION', '', 4, 'true', 'true', 3, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(35, '_NEWSLETTER', '', 5, 'true', 'true', 3, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(40, '_REPORT', '', 1, 'true', 'true', 4, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(50, '_FIELD_MANAGER', '', 4, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(51, '_DASHBOARD', '', 1, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(52, '_CONFIG_SYS', '', 2, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(54, '_PLUGIN_MANAGER', '', 4, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(55, '_LANG', '', 5, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(59, '_CONFIG_ELEARNING', '', 3, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(151, '_ADMIN_RULES', '', 1, 'true', 'true', 15, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(152, '_ADMIN_MANAGER', '', 2, 'true', 'true', 15, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(211, '_COURSES', '', 1, 'true', 'true', 21, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(212, '_COURSEPATH', '', 2, 'true', 'true', 21, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(213, '_CATALOGUE', '', 3, 'true', 'true', 21, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(241, '_CERTIFICATE', '', 1, 'true', 'true', 24, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(242, '_META_CERTIFICATE', '', 2, 'true', 'true', 24, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(251, '_EVENTS', '', 1, 'true', 'true', 25, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(252, '_CATEGORY', '', 2, 'true', 'true', 25, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(253, '_RESERVATION', '', 3, 'true', 'true', 25, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(501, '_FIELD_MANAGER', '', 1, 'true', 'true', 50, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(502, '_CUSTOMFIELD_MANAGER', '', 2, 'true', 'true', 50, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(521, '_CONFIGURATION', '', 1, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(523, '_EVENTMANAGER', '', 5, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:07', '2024-02-16 05:57:54'),
(524, '_IOTASK', '', 7, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:07', '2024-02-16 05:58:13'),
(526, '_PRIVACYPOLICIES', '', 6, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(528, '_CODE', '', 8, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(591, '_MAN_MENU', '', 1, 'true', 'true', 59, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(592, '_MIDDLE_AREA', '', 2, 'true', 'true', 59, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(593, '_QUESTCATEGORY', '', 3, 'true', 'true', 59, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(594, '_TIME_PERIODS', '', 4, 'true', 'true', 59, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(595, '_LABEL', '', 5, 'true', 'true', 59, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(596, '_MYCOURSES', '', 1, 'true', 'true', NULL, NULL, 'lms', '2024-01-12 13:55:07', '2024-02-16 07:46:46'),
(597, '_CATALOGUE', '', 2, 'false', 'true', NULL, NULL, 'lms', '2024-01-12 13:55:07', '2024-02-16 07:44:23'),
(598, '_PUBLIC_FORUM', '', 3, 'true', 'true', NULL, NULL, 'lms', '2024-01-12 13:55:07', '2024-02-16 07:46:51'),
(599, '_HELPDESK', '<span class=\"glyphicon glyphicon-question-sign top-menu__label\"></span>', 5, 'true', 'true', NULL, NULL, 'lms', '2024-01-12 13:55:07', '2024-02-16 07:46:54'),
(602, '_CATEGORIES', '', 1, 'true', 'true', 34, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(603, '_COMMUNICATION_MAN', '', 4, 'true', 'true', 34, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(604, '_DASHBOARD', '', 4, 'false', 'true', NULL, NULL, 'lms', '2024-01-12 13:55:07', '2024-02-16 07:44:47'),
(605, '_DASHBOARD_CONFIGURATION', '', 4, 'true', 'true', 5, NULL, 'framework', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(606, '_MAIL_CONFIG', '', 2, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:08', '2024-02-16 05:57:19'),
(607, '_DOMAIN_CONFIG', '', 4, 'true', 'true', 52, NULL, 'framework', '2024-01-12 13:55:08', '2024-02-16 05:57:34'),
(608, '_MAIL_TEMPLATE', '', 3, 'true', 'true', 52, NULL, 'framework', '2024-02-16 05:53:27', '2024-02-16 05:57:28');

-- --------------------------------------------------------

--
-- Table structure for table `core_menu_under`
--

CREATE TABLE `core_menu_under` (
  `idUnder` int(11) NOT NULL,
  `idMenu` int(11) NOT NULL,
  `module_name` varchar(255) DEFAULT NULL,
  `default_name` varchar(255) NOT NULL,
  `default_op` varchar(255) DEFAULT NULL,
  `associated_token` varchar(255) DEFAULT NULL,
  `of_platform` varchar(255) DEFAULT NULL,
  `sequence` int(11) NOT NULL,
  `class_file` varchar(255) DEFAULT NULL,
  `class_name` varchar(255) DEFAULT NULL,
  `mvc_path` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `core_menu_under`
--

INSERT INTO `core_menu_under` (`idUnder`, `idMenu`, `module_name`, `default_name`, `default_op`, `associated_token`, `of_platform`, `sequence`, `class_file`, `class_name`, `mvc_path`, `created_at`, `updated_at`) VALUES
(11, 11, 'usermanagement', '_LISTUSER', '', 'view', 'framework', 1, '', '', 'adm/usermanagement/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(12, 12, 'groupmanagement', '_MANAGE_GROUPS', '', 'view', 'framework', 1, '', '', 'adm/groupmanagement/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(13, 13, 'competences', '_COMPETENCES', '', 'view', 'framework', 1, '', '', 'adm/competences/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(14, 14, 'functionalroles', '_FUNCTIONAL_ROLE', '', 'view', 'framework', 4, '', '', 'adm/functionalroles/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(22, 22, 'location', '_LOCATION', '', 'view', 'alms', 2, '', '', 'alms/location/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(23, 23, 'games', '_CONTEST', '', 'view', 'alms', 3, '', '', 'alms/games/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(26, 26, 'kb', '_CONTENT_LIBRARY', '', 'view', 'alms', 6, '', '', 'alms/kb/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(27, 27, 'enrollrules', '_ENROLLRULES', '', 'view', 'alms', 7, '', '', 'alms/enrollrules/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(28, 28, 'transaction', '_TRANSACTION', '', 'view', 'alms', 8, '', '', 'alms/transaction/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(31, 31, 'webpages', '_WEBPAGES', 'webpages', 'view', 'alms', 1, 'class.webpages.php', 'Module_Webpages', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(32, 32, 'news', '_NEWS', 'news', 'view', 'alms', 2, 'class.news.php', 'Module_News', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(33, 33, 'internal_news', '_NEWS_INTERNAL', 'news', 'view', 'alms', 3, 'class.internal_news.php', 'Module_Internal_News', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(34, 603, 'communication', '_COMMUNICATION_MAN', '', 'view', 'alms', 1, '', '', 'alms/communication/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(35, 35, 'newsletter', '_NEWSLETTER', 'newsletter', 'view', 'framework', 1, 'class.newsletter.php', 'Module_Newsletter', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(40, 40, 'report', '_REPORT', 'reportlist', 'view', 'alms', 1, 'class.report.php', 'Module_Report', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(51, 51, 'dashboard', '_DASHBOARD', '', 'view', 'framework', 1, '', '', 'adm/dashboard/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(54, 54, 'pluginmanager', '_PLUGIN_MANAGER', '', 'view', 'framework', 4, '', '', 'adm/pluginmanager/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(55, 55, 'lang', '_LANG', '', 'view', 'framework', 5, '', '', 'adm/lang/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(151, 151, 'adminrules', '_ADMIN_RULES', '', 'view', 'framework', 1, '', '', 'adm/adminrules/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(152, 152, 'adminmanager', '_ADMIN_MANAGER', '', 'view', 'framework', 1, '', '', 'adm/adminmanager/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(211, 211, 'course', '_COURSES', '', 'view', 'alms', 1, '', '', 'alms/course/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(212, 212, 'coursepath', '_COURSEPATH', 'pathlist', 'view', 'alms', 2, 'class.coursepath.php', 'Module_Coursepath', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(213, 213, 'catalogue', '_CATALOGUE', 'catlist', 'view', 'alms', 3, 'class.catalogue.php', 'Module_Catalogue', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(241, 241, 'certificate', '_CERTIFICATE', 'certificate', 'mod', 'alms', 1, 'class.certificate.php', 'Module_Certificate', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(242, 242, 'aggregated_certificate', '_AGGREGATED_CERTIFICATE', '', 'view', 'alms', 2, '', '', 'alms/aggregatedcertificate/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(251, 251, 'reservation', '_EVENTS', 'view_event', 'view', 'alms', 1, 'class.reservation.php', 'Module_Reservation', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(252, 252, 'reservation', '_CATEGORY', 'view_category', 'view', 'alms', 2, 'class.reservation.php', 'Module_Reservation', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(253, 253, 'reservation', '_RESERVATION', 'view_registration', 'view', 'alms', 3, 'class.reservation.php', 'Module_Reservation', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(501, 501, 'field_manager', '_FIELD_MANAGER', 'field_list', 'view', 'framework', 1, 'class.field_manager.php', 'Module_Field_Manager', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(502, 502, 'customfield_manager', '_CUSTOMFIELD_MANAGER', 'field_list', 'view', 'framework', 2, 'class.customfield_manager.php', 'Module_Customfield_Manager', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(521, 521, 'setting', '_CONFIGURATION', '', 'view', 'framework', 1, 'class.configuration.php', 'Module_Configuration', 'adm/setting/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(523, 523, 'event_manager', '_EVENTMANAGER', 'display', 'view_event_manager', 'framework', 3, 'class.event_manager.php', 'Module_Event_Manager', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(524, 524, 'iotask', '_IOTASK', 'iotask', 'view', 'framework', 4, 'class.iotask.php', 'Module_IOTask', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(526, 526, 'privacypolicy', '_PRIVACYPOLICIES', '', 'view', 'framework', 6, '', '', 'adm/privacypolicy/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(528, 528, 'code', '_CODE', 'list', 'view', 'framework', 8, 'class.code.php', 'Module_Code', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(591, 591, 'amanmenu', '_MAN_MENU', 'mancustom', 'view', 'alms', 1, 'class.amanmenu.php', 'Module_AManmenu', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(592, 592, 'middlearea', '_MIDDLE_AREA', 'view_area', 'view', 'alms', 2, 'class.middlearea.php', 'Module_MiddleArea', '', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(593, 593, 'questcategory', '_QUESTCATEGORY', '', 'view', 'alms', 3, '', '', 'alms/questcategory/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(594, 594, 'timeperiods', '_TIME_PERIODS', '', 'view', 'alms', 4, '', '', 'alms/timeperiods/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(595, 595, 'label', '_LABEL', '', 'view', 'alms', 5, '', '', 'alms/label/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(596, 596, 'course', '_MYCOURSES', NULL, 'view', 'lms', 1, NULL, NULL, 'lms/mycourses/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(597, 597, 'coursecatalogue', '_CATALOGUE', NULL, 'view', 'lms', 2, NULL, NULL, 'lms/catalog/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(598, 598, 'public_forum', '_PUBLIC_FORUM', 'forum', 'view', 'lms', 3, NULL, NULL, NULL, '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(599, 599, 'helpdesk', '_HELPDESK', 'popup', 'view', 'lms', 1000, NULL, NULL, NULL, '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(602, 602, 'communication', '_CATEGORIES', NULL, 'view', 'framework', 1, NULL, NULL, 'alms/communication/showCategories', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(604, 604, 'course', '_DASHBOARD', NULL, 'view', 'lms', 4, NULL, NULL, 'lms/dashboard/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(605, 605, 'dashboardsettings', '_DASHBOARD_CONFIGURATION', '', 'view', 'framework', 1, '', '', 'adm/dashboardsettings/show', '2024-01-12 13:55:07', '2024-01-12 13:55:07'),
(606, 606, 'mailconfig', '_MAIL_CONFIG', NULL, 'view', 'framework', 1, NULL, NULL, 'adm/mailconfig/show', '2024-01-12 13:55:08', '2024-01-12 13:55:08'),
(607, 607, 'domainconfig', '_DOMAIN_CONFIG', NULL, 'view', 'framework', 1, NULL, NULL, 'adm/domainconfig/show', '2024-01-12 13:55:08', '2024-01-12 13:55:08'),
(608, 608, 'mailconfig', '_MAIL_TEMPLATE', NULL, 'view', 'framework', 1, NULL, NULL, 'adm/mailtemplate/show', '2024-02-16 05:53:27', '2024-02-16 05:53:27');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `core_menu`
--
ALTER TABLE `core_menu`
  ADD PRIMARY KEY (`idMenu`);

--
-- Indexes for table `core_menu_under`
--
ALTER TABLE `core_menu_under`
  ADD PRIMARY KEY (`idUnder`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `core_menu`
--
ALTER TABLE `core_menu`
  MODIFY `idMenu` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=610;

--
-- AUTO_INCREMENT for table `core_menu_under`
--
ALTER TABLE `core_menu_under`
  MODIFY `idUnder` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=610;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
