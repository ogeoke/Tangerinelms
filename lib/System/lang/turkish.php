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

define('_INSTALLER_TITLE', 'Tangerine365 - Kurulum');
define('_NEXT', 'Sonraki Adım');
define('_BACK', 'Geri');
define('_LOADING', 'Yükleniyor');
define('_TRY_AGAIN', 'Tekrar deneyin');
//--------------------------------------
define('_TITLE_STEP1', 'Adım 1: Dil seçimi');
define('_LANGUAGE', 'Dil');
define('_INSTALLER_INTRO_TEXT', 'Tangerine365 is a Learning Management System for companies, schools and public organisations. It manages courses, learning objects, classrooms, certificates and reports.');
// ---------------------------------------
define('_TITLE_STEP2', 'Adım 2: Bilgi');
define('_SERVERINFO', 'Sunucu bilgisi');
define('_SERVER_SOFTWARE', 'Sunucu yazılımı : ');
define('_PHPVERSION', 'PHP Versiyonu : ');
define('_MYSQLCLIENT_VERSION', 'MySQL İstemci Versiyonu : ');
define('_MYSQLSERVER_VERSION', 'MySQL Sunucu Versiyonu : ');
define('_LDAP', 'Ldap : ');
define('_ONLY_IF_YU_WANT_TO_USE_IT', 'Bu uyarıyı sadece eğer LDAP kullanacaksanız dikkate alın ');
define('_OPENSSL', 'Openssl : ');
define('_WARINNG_SOCIAL', 'Consider this warning only if you use social login');

define('_PHPINFO', 'PHP Bilgisi : ');
define('_MAGIC_QUOTES_GPC', 'magic_quotes_gpc : ');
define('_SAFEMODE', 'Güvenli mod : ');
define('_REGISTER_GLOBALS', 'register_global : ');
define('_UPLOAD_MAX_FILESIZE', 'upload_max_filsize : ');
define('_POST_MAX_SIZE', 'post_max_size : ');
define('_MAX_EXECUTION_TIME', 'max_execution_time : ');
define('_ALLOW_URL_FOPEN', 'allow_url_fopen : ');
define('_ALLOW_URL_INCLUDE', 'allow_url_include : ');
define('_ON', 'ON ');
define('_OFF', 'OFF ');

define('_VERSION', 'Tangerine365 versiyonu');
define('_START', 'Başlangıç');
define('_END', 'Final');
// -----------------------------------------
define('_TITLE_STEP3', 'Adım 3: Lisans');
define('_AGREE_LICENSE', 'Lisanslama şartlarını kabul ediyorum');
// -----------------------------------------
define('_TITLE_STEP4', 'Adım 4: Yapılandırma');
define('_SITE_BASE_URL', 'Web sayfasının taban url adresi');
define('_DATABASE_INFO', 'Veritabanı bilgisi');
define('_DB_HOST', 'Adres');
define('_DB_NAME', 'Veritabanı adı');
define('_DB_USERNAME', 'Veritabanı kullanıcısı');
define('_DB_PASS', 'Şifre');
define('_UPLOAD_METHOD', 'Dosya karşıya yükleme yöntemi (tavsiye edilen FTP, eğer evde Windows kullanıcısı iseniz HTTP kullanın');
define('_HTTP_UPLOAD', 'Klasik yöntem (HTTP)');
define('_FTP_UPLOAD', 'Dosyaları FTP kullanarak karşıya yükle');
define('_FTP_INFO', 'FTP erişim verisi');
define('_IF_FTP_SELECTED', '(Eğer karşıya yükleme yöntemi olarak FTP seçtiyseniz)');
define('_FTP_HOST', 'Sunucu adresi');
define('_FTP_PORT', 'Port numarası (genelde doğrudur)');
define('_FTP_USERNAME', 'Kullanıcı adı');
define('_FTP_PASS', 'Şifre');
define('_FTP_CONFPASS', 'Şifre doğrulama');
define('_FTP_PATH', 'FTP yolu (saklanan dosyaların bulunduğu kök dizin, örneğin /htdocs/ /mainfile_html/');
define('_CANT_CONNECT_WITH_DB', 'Veritabanına bağlanılamıyor, lütfen eklenen veriyi kontrol ediniz');
define('_CANT_SELECT_DB', 'Veritabanı seçilemiyor, lütfen eklenen veriyi kontrol ediniz');
define('_CANT_CONNECT_WITH_FTP', "Belirtilen sunucudaki FTP'ye bağlanılamıyor, lütfen eklenen parametreleri kontrol ediniz");
// -----------------------------------------
define('_TITLE_STEP5', 'Adım 5: Yapılandırma');
define('_ADMIN_USER_INFO', 'Yönetici kullanıcı hakkında bilgiler');
define('_ADMIN_USERNAME', 'Kullanıcı adı');
define('_ADMIN_FIRSTNAME', 'İsim');
define('_ADMIN_LASTNAME', 'Soyisim');
define('_ADMIN_PASS', 'Şifre');
define('_ADMIN_CONFPASS', 'Şifre doğrulama');
define('_ADMIN_EMAIL', 'e-posta');
define('_LANG_TO_INSTALL', 'Kurulum yapılacak diller');
// -----------------------------------------
define('_TITLE_STEP6', 'Adım 6: Veritabanı veri yapılandırması');
define('_DATABASE', 'Veritabanı');
define('_DB_IMPORTING', 'Veritabanı içeri aktarılıyor');
define('_LANGUAGES', 'Diller');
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
define('_TITLE_STEP8', 'Adım 8: Kurulum tamamlandı');
define('_INSTALLATION_COMPLETED', 'Kurulum işlemi tamamlandı');
define('_INSTALLATION_DETAILS', 'Detaylar');
define('_SITE_HOMEPAGE', 'Ana Sayfa');
define('_REVEAL_PASSWORD', 'Şifreyi göster');
define('_COMMUNITY', 'Topluluk');
define('_COMMERCIAL_SERVICES', 'Ticari Servisler');
define('_CONFIG_FILE_NOT_SAVED', 'Kurulum config.php dosyasını kaydetmekte başarısız oldu, tekrar karşıdan yükleyip üzerine kaydediniz.');
define('_DOWNLOAD_CONFIG', 'Karşıdan yükleme yapılandırması');
define('_CHECKED_DIRECTORIES', 'Dosyaların kaydedildiği bazı dizinler mevcut değil ya da gerekli yetkiler yok');
define('_CHECKED_FILES', 'Belirli dosyalarda yeterli yetkiler yok');
// -----------------------------------------
define('_UPGRADER_TITLE', 'Tangerine365 - Güncelleme');
define('_UPGRADE_CONFIG', 'config.php dosyası güncelleniyor');
define('_UPG_CONFIG_OK', 'Config.php dosyası başarıyla güncellendi');
define('_UPG_CONFIG_NOT_CHANGED', 'Config.php already updated');
define('_UPG_CONFIG_NOT_SAVED', 'config.php güncelleme işlemi başarısız oldu.');
define('_UPGRADING', 'Güncelleme yapılıyor');
define('_UPGRADING_LANGUAGES', 'Güncelleme dilleri');
define('_UPGRADE_COMPLETE', 'Güncelleme tamamlandı');
