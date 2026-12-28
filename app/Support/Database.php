<?php
declare(strict_types=1);
namespace App\Support;
use PDO;
use Throwable;
final class Database {
    private static ?self $instance = null;
    private object $pdo;
    public string $driver;
    private int $depth = 0;
    private function __construct() {
        $this->driver = (string)env('DB_DRIVER', 'mysql');
        if ($this->driver === 'sqlite') {
            $file = (string)env('DB_DATABASE', ROOT.'/storage/hmis.sqlite');
            if (in_array('sqlite', PDO::getAvailableDrivers(), true)) $this->pdo = new PDO('sqlite:'.$file);
            elseif (env('APP_ENV') === 'testing' && env('HMIS_TEST_FFI') === '1') {
                require_once ROOT.'/tests/SqliteDriver.php';
                $this->pdo = new \HmisTests\SqliteDriver($file);
            } else throw new \RuntimeException('Enable the PDO SQLite extension.');
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $this->pdo->exec('PRAGMA busy_timeout=5000');
        } else {
            $name = (string)env('DB_DATABASE', 'hmis');
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) throw new \RuntimeException('Invalid database name.');
            $dsn = 'mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';dbname='.$name.';charset=utf8mb4';
            $this->pdo = new PDO($dsn, (string)env('DB_USERNAME','root'), (string)env('DB_PASSWORD',''));
        }
        if ($this->pdo instanceof PDO) {
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            if ($this->driver !== 'sqlite') $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }
    }
    public static function get(): self { return self::$instance ??= new self(); }
    public function all(string $sql, array $params=[]): array { $s=$this->pdo->prepare($sql); $s->execute(array_values($params)); return $s->fetchAll(PDO::FETCH_ASSOC); }
    public function one(string $sql, array $params=[]): ?array { return $this->all($sql,$params)[0] ?? null; }
    public function value(string $sql, array $params=[]): mixed { $r=$this->one($sql,$params); return $r ? reset($r) : null; }
    public function execute(string $sql, array $params=[]): int { $s=$this->pdo->prepare($sql); $s->execute(array_values($params)); return $s->rowCount(); }
    public function raw(string $sql): void { $this->pdo->exec($sql); }
    public function insert(string $table, array $data): int {
        $columns = array_keys($data); $this->identifier($table); foreach ($columns as $c) $this->identifier($c);
        $this->execute('INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($data),'?')).')', array_values($data));
        return (int)$this->pdo->lastInsertId();
    }
    public function update(string $table, int $id, array $data): void {
        $this->identifier($table); foreach(array_keys($data) as $c) $this->identifier($c);
        $set=implode(',',array_map(fn($c)=>'`'.$c.'`=?',array_keys($data)));
        $this->execute('UPDATE `'.$table.'` SET '.$set.' WHERE id=?',[...array_values($data),$id]);
    }
    private function identifier(string $name): void { if(!preg_match('/^[a-z_][a-z0-9_]*$/',$name)) throw new \InvalidArgumentException('Unsafe identifier.'); }
    public function lock(): string { return $this->driver === 'sqlite' ? '' : ' FOR UPDATE'; }
    public function transaction(callable $fn): mixed {
        if ($this->depth > 0) return $fn($this);
        $this->depth++;
        try {
            $this->pdo->exec($this->driver==='sqlite' ? 'BEGIN IMMEDIATE' : 'START TRANSACTION');
            $result=$fn($this); $this->pdo->exec('COMMIT'); return $result;
        } catch (Throwable $e) { try {$this->pdo->exec('ROLLBACK');} catch(Throwable) {} throw $e; }
        finally { $this->depth--; }
    }
}
