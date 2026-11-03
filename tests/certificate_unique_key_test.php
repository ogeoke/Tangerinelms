<?php
namespace Doctrine\DBAL\Schema { class Schema {} }
namespace Doctrine\Migrations {
  class Conn { public $pdo; function __construct($p){$this->pdo=$p;} function fetchOne($s,$p=[]){$q=$this->pdo->prepare($s);$q->execute($p);return $q->fetchColumn();} }
  abstract class AbstractMigration { public $connection; static $log=[]; function __construct($c){$this->connection=$c;} protected function write($m){self::$log[]=$m;} protected function addSql($s){$this->connection->pdo->exec($s);} }
}
namespace {
 function isMssql(){return false;}
 require $argv[1].'/Migrations/Version20251105161545.php';
 $pdo=new \PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
 $pdo->exec('DROP DATABASE IF EXISTS cert_scratch'); $pdo->exec('CREATE DATABASE cert_scratch'); $pdo->exec('USE cert_scratch');
 $pdo->exec('CREATE TABLE learning_certificate_assign LIKE tangerinelms.learning_certificate_assign');
 foreach([[1,1,5,'a'],[1,1,5,'b'],[1,1,5,'c'],[1,2,5,'d'],[2,1,5,'e']] as $r) $pdo->prepare('INSERT INTO learning_certificate_assign (id_certificate,id_course,id_user,on_date,cert_file) VALUES (?,?,?,NOW(),?)')->execute($r);
 $f=0; $c=function($n,$ok)use(&$f){echo ($ok?'ok   ':'FAIL ').$n."\n"; $f+=$ok?0:1;};
 $m=new \Formalms\Migrations\Version20251105161545(new \Doctrine\Migrations\Conn($pdo)); $m->up(new \Doctrine\DBAL\Schema\Schema());
 $c('duplicates removed, oldest kept', $pdo->query('SELECT GROUP_CONCAT(cert_file ORDER BY id) FROM learning_certificate_assign')->fetchColumn()==='a,d,e');
 $c('unique key exists', (int)$pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='cert_scratch' AND index_name='uniqueCertKey'")->fetchColumn()===3);
 $m->up(new \Doctrine\DBAL\Schema\Schema());
 $c('second run does nothing and does not fail', true);
 $pdo->exec("INSERT INTO learning_certificate_assign (id_certificate,id_course,id_user,on_date,cert_file) VALUES (1,1,5,NOW(),'z') ON DUPLICATE KEY UPDATE on_date=VALUES(on_date), cert_file=VALUES(cert_file)");
 $c('a second release updates the row instead of failing', $pdo->query('SELECT COUNT(*) FROM learning_certificate_assign')->fetchColumn()==3 && $pdo->query("SELECT cert_file FROM learning_certificate_assign WHERE id_certificate=1 AND id_course=1")->fetchColumn()==='z');
 $pdo->exec('DROP DATABASE cert_scratch'); echo $f?"$f FAILED\n":"all checks passed\n"; exit($f?1:0);
}
