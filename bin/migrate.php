<?php
declare(strict_types=1);
use App\Core\Database;
use App\Core\Env;
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require dirname(__DIR__).'/app/bootstrap.php';
$apply=in_array('--apply',$argv,true);
$directory=dirname(__DIR__).'/database/migrations';
$files=glob($directory.'/*.sql')?:[];sort($files,SORT_STRING);
if(!$apply){
 fwrite(STDOUT,"DRY RUN — no database connection or changes.\n");
 foreach($files as $file){$sql=file_get_contents($file);$parts=preg_split('/;\s*(?:\r?\n|$)/',is_string($sql)?$sql:'')?:[];$parts=array_filter(array_map('trim',$parts),static fn(string $v):bool=>$v!=='');fwrite(STDOUT,'PLAN '.basename($file).' ('.count($parts)." statements)\n");}
 exit(0);
}
if(getenv('MIGRATIONS_ENABLED')!=='1'||getenv('MIGRATIONS_BACKUP_CONFIRMED')!=='1'){fwrite(STDERR,"Blocked: set MIGRATIONS_ENABLED=1 and MIGRATIONS_BACKUP_CONFIRMED=1.\n");exit(2);}
if(Env::get('APP_ENV','development')==='production'&&getenv('MIGRATIONS_ALLOW_PRODUCTION')!=='1'){fwrite(STDERR,"Blocked on production without MIGRATIONS_ALLOW_PRODUCTION=1.\n");exit(2);}
$pdo=Database::pdo();
$pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) NOT NULL PRIMARY KEY,applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$lockStatement = $pdo->query("SELECT GET_LOCK('menuchi_schema_migrations',10)");
$lockAcquired = (int) $lockStatement->fetchColumn() === 1;
$lockStatement->closeCursor();
if (!$lockAcquired) {
    fwrite(STDERR, "Could not acquire migration lock.\n");
    exit(3);
}
$exitCode=0;
try{
 foreach($files as $file){
  $name=basename($file);$check=$pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration=?');$check->execute([$name]);
  if($check->fetchColumn()){fwrite(STDOUT,"SKIP {$name}\n");continue;}
  $sql=file_get_contents($file);if(!is_string($sql))throw new RuntimeException("Cannot read {$name}");
  $parts=preg_split('/;\s*(?:\r?\n|$)/',$sql)?:[];$parts=array_values(array_filter(array_map('trim',$parts),static fn(string $v):bool=>$v!==''));
  fwrite(STDOUT,'APPLY '.$name.' ('.count($parts)." statements)\n");
  foreach($parts as $index=>$statement){
   try{$pdo->exec($statement);}catch(\Throwable $e){throw new RuntimeException($name.' statement '.($index+1).' failed: '.$e->getMessage(),0,$e);}
  }
  $insert=$pdo->prepare('INSERT INTO schema_migrations(migration) VALUES(?)');$insert->execute([$name]);fwrite(STDOUT,"DONE {$name}\n");
 }
}catch(\Throwable $e){
 fwrite(STDERR,'Migration failed: '.$e->getMessage()."\n");
 $exitCode=1;
} finally {
    $releaseStatement = $pdo->query("SELECT RELEASE_LOCK('menuchi_schema_migrations')");
    $releaseStatement->fetchColumn();
    $releaseStatement->closeCursor();
}
if($exitCode!==0)exit($exitCode);
