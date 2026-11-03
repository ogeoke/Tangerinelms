<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

define('_INSTALLER_TITLE', 'Tangerine365 - Instalacja');
define('_NEXT', 'Dalej');
define('_BACK', 'Cofnij');
define('_LOADING', 'Ładowanie');
define('_TRY_AGAIN', 'Spróbuj ponownie');
//--------------------------------------
define('_TITLE_STEP1', 'Krok 1: wybierz język');
define('_LANGUAGE', 'Język');
define('_INSTALLER_INTRO_TEXT', 'Tangerine365 is a Learning Management System for companies, schools and public organisations. It manages courses, learning objects, classrooms, certificates and reports.');
// ---------------------------------------
define('_TITLE_STEP2', 'Krok 2: Informacje');
define('_SERVERINFO', 'Informacje o serwerze');
define('_SERVER_SOFTWARE', 'Oprogramowanie serwera : ');
define('_PHPVERSION', 'Wersja PHP  : ');
define('_MYSQLCLIENT_VERSION', 'Wersja klienta MySQL : ');
define('_MYSQLSERVER_VERSION', 'Wersja serwera MySQL : ');
define('_LDAP', 'Ldap : ');
define('_ONLY_IF_YU_WANT_TO_USE_IT', 'Weź pod uwagę to ostrzeżenie tylko jeżeli masz zamiar korzystać z LDAP ');
define('_OPENSSL', 'Openssl : ');
define('_WARINNG_SOCIAL', 'Consider this warning only if you use social login');

define('_PHPINFO', 'Informacje o PHP : ');
define('_MAGIC_QUOTES_GPC', 'magic_quotes_gpc : ');
define('_SAFEMODE', 'Safe mode : ');
define('_REGISTER_GLOBALS', 'register_global : ');
define('_UPLOAD_MAX_FILESIZE', 'upload_max_filsize : ');
define('_POST_MAX_SIZE', 'post_max_size : ');
define('_MAX_EXECUTION_TIME', 'max_execution_time : ');
define('_ALLOW_URL_FOPEN', 'allow_url_fopen : ');
define('_ALLOW_URL_INCLUDE', 'allow_url_include : ');
define('_ON', 'ON ');
define('_OFF', 'OFF ');
// -----------------------------------------
define('_TITLE_STEP3', 'Krok 3: Licencja');
define('_AGREE_LICENSE', 'Zgadzam się na warunki Licencji');
// -----------------------------------------
define('_TITLE_STEP4', 'Krok 4: Konfiguracja');
define('_SITE_BASE_URL', 'Postawowy adres url strony');
define('_DATABASE_INFO', 'Informacje o bazie danych');
define('_DB_HOST', 'Adres');
define('_DB_NAME', 'Nazwa bazy danych');
define('_DB_USERNAME', 'Użytkownik bazy danych');
define('_DB_PASS', 'Hasło');
define('_UPLOAD_METHOD', 'Sposób ładowania pliku (sugerowane FTP, jeżeli korzystasz z windows w domu użyj HTTP');
define('_HTTP_UPLOAD', 'Metoda klasyczna (HTTP)');
define('_FTP_UPLOAD', 'Załaduj pliki korzystając z FTP');
define('_FTP_INFO', 'Sposób dostępu FTP');
define('_IF_FTP_SELECTED', '(Jeżeli wybrałeś FTP jako metodę ładowania)');
define('_FTP_HOST', 'Adres Serwera');
define('_FTP_PORT', 'Numer Portu (zazwyczaj jest poprawny)');
define('_FTP_USERNAME', 'Nazwa użytkownika');
define('_FTP_PASS', 'Hasło');
define('_FTP_CONFPASS', 'Potwierdź hasło');
define('_FTP_PATH', 'Ścieżka FTP (do miejsca gdzie są przechowywane pliki, np. /htdocs/ /mainfile_html/');
define('_CANT_CONNECT_WITH_DB', 'Brak połączenia z bazą danych, sprawdź wprowadzone informacje');
define('_CANT_SELECT_DB', 'Brak możliwości wybrania bazy danych, sprawdź wprowadzone dane');
define('_CANT_CONNECT_WITH_FTP', 'Brak możliwości połączenia z podanym serwerem ftp, sprawdź podane parametry');
// -----------------------------------------
define('_TITLE_STEP5', 'Krok 5: Konfiguracja');
define('_ADMIN_USER_INFO', 'Informacje o administratorze');
define('_ADMIN_USERNAME', 'Nazwa użytkownika');
define('_ADMIN_FIRSTNAME', 'Imię');
define('_ADMIN_LASTNAME', 'Nazwisko');
define('_ADMIN_PASS', 'Hasło');
define('_ADMIN_CONFPASS', 'Potwierdź hasło');
define('_ADMIN_EMAIL', 'e-mail');
define('_LANG_TO_INSTALL', 'Języki do zainstalowania');
// -----------------------------------------
define('_TITLE_STEP6', 'Krok 6: konfiguracja bazy danych');
define('_DATABASE', 'Baza danych');
define('_DB_IMPORTING', 'Import bazy danych');
define('_LANGUAGES', 'Języki');
// -----------------------------------------
define('_TITLE_STEP7', 'Step 7: Configurazione SMTP');
define('_SMTP_INFO', "Sarà possibile impostare la configurazione dell'SMTP da backoffice o da config.");
define('_USE_SMTP_DATABASE', 'Impostazioni SMTP su Database');
define('_USE_SMTP', 'Usa SMTP');
define('_SMTP_HOST', 'Host SMTP');
define('_SMTP_PORT', 'Porta SMTP');
define('_SMTP_SECURE', 'Tipo di sicurezza');
define('_SMTP_AUTO_TLS', 'Impostazione Auto TLS SMTP');
define('_SMTP_USER', 'User SMTP');
define('_SMTP_PWD', 'Password SMTP');
define('_SMTP_DEBUG', 'Debug SMTP');
define('_CANT_CONNECT_SMTP', 'impossibile connettersi al server SMTP selezionato');
// -----------------------------------------
define('_TITLE_STEP8', 'Krok 8: Instalacja zakończona');
define('_INSTALLATION_COMPLETED', 'Instalacja została zakończona');
define('_INSTALLATION_DETAILS', 'Szczegóły');
define('_SITE_HOMEPAGE', 'Strona domowa');
define('_REVEAL_PASSWORD', 'Pokaż hasło');
define('_COMMUNITY', 'Społeczność');
define('_COMMERCIAL_SERVICES', 'Usługi handlowe');
define('_CONFIG_FILE_NOT_SAVED', 'Instalator nie mógł zapisać pliku config.php, pobierz go i nadpisz online.');
define('_DOWNLOAD_CONFIG', 'Pobierz plik config');
define('_CHECKED_DIRECTORIES', 'Niektóre z folderów gdzie są przechowywane pliki nie istnieją lub nie mają prawidłowego prawa dostępu');
define('_CHECKED_FILES', 'Niektóre z plików nie mają właściwego prawa dostępu');
// -----------------------------------------
define('_UPGRADER_TITLE', 'Tangerine365 - Aktualizacja');
define('_UPGRADE_CONFIG', 'Aktualizacja pliku config.php');
define('_UPG_CONFIG_OK', 'Config.php został zaktualizowany');
define('_UPG_CONFIG_NOT_CHANGED', 'Config.php already updated');
define('_UPG_CONFIG_NOT_SAVED', 'Proces aktualizacji pliku config.php sie nie powiódł .');
define('_UPGRADING', 'Aktualizacja w trakcie');
define('_UPGRADING_LANGUAGES', 'Aktualizacja języków');
define('_UPGRADE_COMPLETE', 'Aktualizacja zakończona');
