<?php

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Driver\PDO\PDOException;

if (file_exists(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}
else {

    if(file_exists(sys_get_temp_dir(). '/config.php')) {
        require sys_get_temp_dir(). '/config.php';
    }
    
}

\Tangerine365\db\DbConn::getInstance(null,$cfg);

try 
{
    $connection = DriverManager::getConnection([
        'driver' => 'pdo_mysql',
        'user' => $cfg['db_user'],
        'password' => $cfg['db_pass'],
        'dbname' => $cfg['db_name'],
        'host' => $cfg['db_host']
    ]);
    // the CLI does not go through Tangerine365Migrator::setup(), so rename pre-Tangerine365 version rows here too
    $storage = (new \Doctrine\Migrations\Configuration\Migration\YamlFile(__DIR__ . '/migrations.yaml'))
        ->getConfiguration()->getMetadataStorageConfiguration();
    \Tangerine365\lib\Database\Tangerine365Migrator::renameLegacyVersions($connection, $storage);

    return $connection;
} catch(\PDOException $pdoException) {

}
catch (Exception $e) {
  
}

