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

define('_INSTALLER_TITLE', 'Tangerine365 - インストール');
define('_NEXT', '進む');
define('_BACK', '戻る');
define('_LOADING', 'ローディング');
define('_TRY_AGAIN', 'もう一度試す');
//--------------------------------------
define('_TITLE_STEP1', 'ステップ1: 言語を選ぶ');
define('_LANGUAGE', '言語');
define('_INSTALLER_INTRO_TEXT', 'Tangerine365 is a Learning Management System for companies, schools and public organisations. It manages courses, learning objects, classrooms, certificates and reports.');
// ---------------------------------------
define('_TITLE_STEP2', 'ステップ2: 情報');
define('_SERVERINFO', 'サーバ情報');
define('_SERVER_SOFTWARE', 'サーバソフトウェア : ');
define('_PHPVERSION', 'PHPバージョン : ');
define('_MYSQLCLIENT_VERSION', 'MySQLクライアントバージョン : ');
define('_MYSQLSERVER_VERSION', 'MySQLサーバーバージョン : ');
define('_LDAP', 'LDAP : ');
define('_ONLY_IF_YU_WANT_TO_USE_IT', 'この警告はLDAPを使う場合のみ考慮してください');
define('_OPENSSL', 'Openssl : ');
define('_WARINNG_SOCIAL', 'Consider this warning only if you use social login');

define('_PHPINFO', 'PHP情報 : ');
define('_MAGIC_QUOTES_GPC', 'magic_quotes_gpc : ');
define('_SAFEMODE', 'セーフモード : ');
define('_REGISTER_GLOBALS', 'register_global : ');
define('_UPLOAD_MAX_FILESIZE', 'upload_max_filsize : ');
define('_POST_MAX_SIZE', 'post_max_size : ');
define('_MAX_EXECUTION_TIME', 'max_execution_time : ');
define('_ALLOW_URL_FOPEN', 'allow_url_fopen : ');
define('_ALLOW_URL_INCLUDE', 'allow_url_include : ');
define('_ON', 'ON ');
define('_OFF', 'OFF ');

define('_VERSION', 'Tangerine365バージョン');
define('_START', '開始');
define('_END', '終了');
// -----------------------------------------
define('_TITLE_STEP3', 'ステップ3: ライセンス');
define('_AGREE_LICENSE', 'ライセンス条件に同意します');
// -----------------------------------------
define('_TITLE_STEP4', 'ステップ4: 設定');
define('_SITE_BASE_URL', 'ウェブサイトのベースURL');
define('_DATABASE_INFO', 'データベース情報');
define('_DB_HOST', 'アドレス');
define('_DB_NAME', 'データベース名');
define('_DB_USERNAME', 'データベースユーザ');
define('_DB_PASS', 'パスワード');
define('_UPLOAD_METHOD', 'ファイルアップロードの方法 (FTP推奨、家庭のWindowsの場合はHTTP)');
define('_HTTP_UPLOAD', '普通の方法 (HTTP)');
define('_FTP_UPLOAD', 'FTPでファイルをアップロードする');
define('_FTP_INFO', 'FTPアクセスデータ');
define('_IF_FTP_SELECTED', '(アップロード方法にFTPを選択した場合)');
define('_FTP_HOST', 'サーバアドレス');
define('_FTP_PORT', 'ポート番号(大抵はこのまま)');
define('_FTP_USERNAME', 'ユーザ名');
define('_FTP_PASS', 'パスワード');
define('_FTP_CONFPASS', 'パスワード確認');
define('_FTP_PATH', 'FTPパス (ファイルが保存されるルートです。 例: /htdocs/ /mainfile_html/)');
define('_CANT_CONNECT_WITH_DB', 'DBに接続できません。入力したデータを確認してください');
define('_CANT_SELECT_DB', 'DBを選択できません。入力したデータを確認してください');
define('_CANT_CONNECT_WITH_FTP', 'FTPで指定されたサーバに接続できません。入力したパラメータを確認してください');
// -----------------------------------------
define('_TITLE_STEP5', 'ステップ5: 設定');

define('_ADMIN_USER_INFO', '管理者ユーザに関する情報');
define('_ADMIN_USERNAME', 'ユーザ名');
define('_ADMIN_FIRSTNAME', '名');
define('_ADMIN_LASTNAME', '姓');
define('_ADMIN_PASS', 'パスワード');
define('_ADMIN_CONFPASS', 'パスワード確認');
define('_ADMIN_EMAIL', 'e-mail');
define('_LANG_TO_INSTALL', 'インストールする言語');
// -----------------------------------------
define('_TITLE_STEP6', 'ステップ6: データベースデータセットアップ');
define('_DATABASE', 'データベース');
define('_DB_IMPORTING', 'データベースのインポート');
define('_LANGUAGES', '言語');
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
define('_TITLE_STEP8', 'ステップ7: インストール完了');
define('_INSTALLATION_COMPLETED', 'インストールは完了しました');
define('_INSTALLATION_DETAILS', '詳細');
define('_SITE_HOMEPAGE', 'ホーム');
define('_REVEAL_PASSWORD', 'パスワードを表示');
define('_COMMUNITY', 'コミュニティ');
define('_COMMERCIAL_SERVICES', 'コマーシャルサービス');
define('_CONFIG_FILE_NOT_SAVED', 'インストーラはconfig.phpを保存できませんでした。ダウンロードして上書きしてください。');
define('_DOWNLOAD_CONFIG', 'configをダウンロード');
define('_CHECKED_DIRECTORIES', 'ファイルが保存されるディレクトリが存在しないか必要なパーミッションがありません');
define('_CHECKED_FILES', '一部のファイルに適切なパーミッションがありません');
// -----------------------------------------
define('_UPGRADER_TITLE', 'Tangerine365 - アップグレード');
define('_UPGRADE_CONFIG', 'config.phpをアップグレード中');
define('_UPG_CONFIG_OK', 'config.phpは無事アップデートされました');
define('_UPG_CONFIG_NOT_CHANGED', 'Config.php already updated');
define('_UPG_CONFIG_NOT_SAVED', 'config.phpのアップデートに失敗しました。');
define('_UPGRADING', 'アップグレード中');
define('_UPGRADING_LANGUAGES', '言語のアップグレード');
define('_UPGRADE_COMPLETE', 'アップグレード完了');
