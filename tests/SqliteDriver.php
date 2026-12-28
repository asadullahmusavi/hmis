<?php
/** Test-only adapter for this build sandbox, which lacks PDO drivers.
 * The shipped app uses native PDO MySQL/MariaDB. This adapter is gated to APP_ENV=testing.
 */
declare(strict_types=1);
namespace HmisTests;
use FFI;
final class SqliteDriver {
    public FFI $ffi; public mixed $handle;
    public function __construct(string $file) {
        $this->ffi=FFI::cdef('typedef struct sqlite3 sqlite3; typedef struct sqlite3_stmt sqlite3_stmt;
        int sqlite3_open(const char*, sqlite3**); int sqlite3_close(sqlite3*);
        const char* sqlite3_errmsg(sqlite3*); int sqlite3_exec(sqlite3*,const char*,void*,void*,char**);
        int sqlite3_prepare_v2(sqlite3*,const char*,int,sqlite3_stmt**,const char**);
        int sqlite3_bind_null(sqlite3_stmt*,int); int sqlite3_bind_int64(sqlite3_stmt*,int,long long);
        int sqlite3_bind_double(sqlite3_stmt*,int,double); int sqlite3_bind_text(sqlite3_stmt*,int,const char*,int,void*);
        int sqlite3_step(sqlite3_stmt*); int sqlite3_finalize(sqlite3_stmt*);
        int sqlite3_column_count(sqlite3_stmt*); const char* sqlite3_column_name(sqlite3_stmt*,int);
        int sqlite3_column_type(sqlite3_stmt*,int); long long sqlite3_column_int64(sqlite3_stmt*,int);
        double sqlite3_column_double(sqlite3_stmt*,int); const char* sqlite3_column_text(sqlite3_stmt*,int);
        int sqlite3_changes(sqlite3*); long long sqlite3_last_insert_rowid(sqlite3*);', 'libsqlite3.so.0');
        $p=$this->ffi->new('sqlite3*'); $r=$this->ffi->sqlite3_open($file,FFI::addr($p)); $this->handle=$p;
        if($r!==0) throw new \RuntimeException('SQLite cannot open test database.');
    }
    public function exec(string $sql): int { $r=$this->ffi->sqlite3_exec($this->handle,$sql,null,null,null); if($r!==0) throw new \RuntimeException((string)$this->ffi->sqlite3_errmsg($this->handle)); return $this->ffi->sqlite3_changes($this->handle); }
    public function prepare(string $sql): SqliteStatement { return new SqliteStatement($this,$sql); }
    public function lastInsertId(): string { return (string)$this->ffi->sqlite3_last_insert_rowid($this->handle); }
}
final class SqliteStatement {
    private array $rows=[]; private int $affected=0;
    public function __construct(private SqliteDriver $db,private string $sql) {}
    public function execute(array $params=[]): bool {
        $f=$this->db->ffi; $s=$f->new('sqlite3_stmt*');
        if($f->sqlite3_prepare_v2($this->db->handle,$this->sql,-1,FFI::addr($s),null)!==0) throw new \RuntimeException((string)$f->sqlite3_errmsg($this->db->handle).' SQL: '.$this->sql);
        try {
            foreach($params as $i=>$v) {
                if($v===null) $r=$f->sqlite3_bind_null($s,$i+1);
                elseif(is_int($v)||is_bool($v)) $r=$f->sqlite3_bind_int64($s,$i+1,(int)$v);
                elseif(is_float($v)) $r=$f->sqlite3_bind_double($s,$i+1,$v);
                else $r=$f->sqlite3_bind_text($s,$i+1,(string)$v,-1,FFI::cast('void*',-1));
                if($r!==0) throw new \RuntimeException('SQLite binding failed.');
            }
            $this->rows=[];
            while(($r=$f->sqlite3_step($s))===100) {
                $row=[]; for($i=0;$i<$f->sqlite3_column_count($s);$i++) {
                    $name=(string)$f->sqlite3_column_name($s,$i); $type=$f->sqlite3_column_type($s,$i);
                    $row[$name]=match($type) {1=>$f->sqlite3_column_int64($s,$i),2=>$f->sqlite3_column_double($s,$i),5=>null,default=>(string)$f->sqlite3_column_text($s,$i)};
                } $this->rows[]=$row;
            }
            if($r!==101) throw new \RuntimeException((string)$f->sqlite3_errmsg($this->db->handle));
            $this->affected=$f->sqlite3_changes($this->db->handle); return true;
        } finally {$f->sqlite3_finalize($s);}
    }
    public function fetchAll(int $mode=0): array {return $this->rows;}
    public function rowCount(): int {return $this->affected;}
}
