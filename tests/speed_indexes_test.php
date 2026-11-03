<?php
namespace Doctrine\DBAL\Schema { class Schema {} }
namespace Doctrine\Migrations {
  class Conn { public $pdo; function __construct($p){$this->pdo=$p;} function fetchAllAssociative($s,$p=[]){$q=$this->pdo->prepare($s);$q->execute($p);return $q->fetchAll(\PDO::FETCH_ASSOC);} }
  abstract class AbstractMigration { public $connection; static $n=0; static $log=[]; function __construct($c){$this->connection=$c;} protected function write($m){self::$log[]=$m;} protected function addSql($s){self::$n++; $this->connection->pdo->exec($s);} }
}
namespace { function isMssql(){return false;}
 require $argv[1].'/Migrations/Version20261103000100.php';
 $pdo=new \PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
 $pdo->exec('DROP DATABASE IF EXISTS idx_scratch'); $pdo->exec('CREATE DATABASE idx_scratch'); 
 foreach(['learning_course','learning_course_editions','learning_courseuser','learning_course_date','learning_category','learning_organization','learning_organization_access','core_org_chart_tree','core_lang_language','core_user','learning_testtrack','learning_tracksession','learning_catalogue_member','learning_kb_res','core_plugin','core_requests','core_user_temp'] as $t){ try{$pdo->exec("CREATE TABLE idx_scratch.$t LIKE tangerinelms.$t");}catch(\Throwable $e){echo "no table $t\n";} }
 $pdo->exec('USE idx_scratch');
 $m=new \Formalms\Migrations\Version20261103000100(new \Doctrine\Migrations\Conn($pdo));
 $m->up(new \Doctrine\DBAL\Schema\Schema()); $first=\Doctrine\Migrations\AbstractMigration::$n;
 $m->up(new \Doctrine\DBAL\Schema\Schema()); $second=\Doctrine\Migrations\AbstractMigration::$n-$first;
 echo "first run created $first indexes, second run $second\n";
 foreach(\Doctrine\Migrations\AbstractMigration::$log as $l) echo $l,"\n";
 $pdo->exec('DROP DATABASE idx_scratch'); }
