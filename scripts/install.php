<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=dirname(__DIR__);$demo=in_array('--demo',$argv,true);
$generatePassword=in_array('--generate-password',$argv,true);
try {
    if(version_compare(PHP_VERSION,'8.2.0','<')) throw new RuntimeException('PHP 8.2 or newer is required.');
    foreach(['pdo','pdo_mysql','openssl'] as $extension) if(!extension_loaded($extension)) throw new RuntimeException('Enable PHP extension: '.$extension);
    if(!is_file($root.'/.env')) {
        $env=file_get_contents($root.'/.env.example');
        $env=preg_replace('/^APP_KEY=.*$/m','APP_KEY='.base64_encode(random_bytes(32)),$env);
        if($demo)$env=str_replace('DEMO_MODE=false','DEMO_MODE=true',$env);
        if(file_put_contents($root.'/.env',$env,LOCK_EX)===false) throw new RuntimeException('Cannot write .env.');
        @chmod($root.'/.env',0600);
    }
    // A manually copied .env.example may have an empty key. Generate it once,
    // before loading configuration; never replace a non-empty encryption key.
    $envText=file_get_contents($root.'/.env');
    if(preg_match('/^APP_KEY=\s*$/m',$envText)) {
        $envText=preg_replace('/^APP_KEY=\s*$/m','APP_KEY='.base64_encode(random_bytes(32)),$envText);
        if(file_put_contents($root.'/.env',$envText,LOCK_EX)===false) throw new RuntimeException('Cannot save the encryption key.');
        @chmod($root.'/.env',0600);
    }
    require $root.'/app/bootstrap.php';
    if(env('APP_ENV')==='production') throw new RuntimeException('This local installer is disabled in production. Use a reviewed production deployment procedure.');
    $key=base64_decode((string)env('APP_KEY',''),true);
    if($key===false||strlen($key)!==32) throw new RuntimeException('Set APP_KEY to base64 of 32 random bytes before installation.');
    $name=(string)env('DB_DATABASE','hmis');if(!preg_match('/^[a-zA-Z0-9_]+$/',$name)) throw new RuntimeException('Invalid database name.');
    $pdo=new PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';charset=utf8mb4',(string)env('DB_USERNAME','root'),(string)env('DB_PASSWORD',''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $check=$pdo->prepare('SELECT table_name FROM information_schema.tables WHERE table_schema=?');$check->execute([$name]);$tables=$check->fetchAll(PDO::FETCH_COLUMN);
    if(count($tables)>0&&!in_array('schema_migrations',$tables,true)) throw new RuntimeException('The target database is not empty and is not recognized as HMIS. Installation stopped without changing its tables.');
    \App\Support\Migrator::run();\App\Support\HrMigrator::migrate();\App\Support\FingerprintMigrator::migrate();\App\Support\PatientRecoveryMigration::migrate();$db=\App\Support\Database::get();
    echo "Database ready: $name\n";
    if((int)$db->value('SELECT COUNT(*) FROM users')===0) {
        // Resolve credentials only for a genuinely new installation. Never reset users.
        $credentials=\App\Support\InstallerCredentials::resolve((string)getenv('HMIS_ADMIN_EMAIL'),(string)getenv('HMIS_ADMIN_PASSWORD'),$generatePassword);
        $email=$credentials['email'];$password=$credentials['password'];
        $admin=$db->insert('users',['name'=>'Hospital administrator','email'=>strtolower($email),'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'role'=>'admin','active'=>1,'must_change_password'=>1,'created_at'=>now(),'updated_at'=>now()]);
        echo "Administrator created. You must change the temporary password on first sign-in.\n";
        if($generatePassword) {
            // Show only after a successful INSERT, and before optional seeding can fail.
            // Do not pipe this command to public logs or share a screenshot of the password.
            echo "Administrator email: $email\nTemporary administrator password: $password\nSave this password privately. It is not saved in a plaintext file.\n";
        }
        unset($credentials,$password);
    } else {$admin=(int)$db->value("SELECT id FROM users WHERE role='admin' AND active=1 ORDER BY id LIMIT 1");echo "Existing accounts preserved. No passwords were reset.\n";}
    if($demo) {
        if(env('DEMO_MODE')!=='true') throw new RuntimeException('Demo seeding is disabled in .env. Use a separate empty database and DEMO_MODE=true.');
        if(!$admin) throw new RuntimeException('An active administrator is required.');
        require $root.'/database/SyntheticSeeder.php';$counts=SyntheticSeeder::run($admin);echo 'Synthetic training data added: '.$counts['patients']." patients, ".$counts['beds']." beds.\n";
    }
    echo "Installation complete. Start with scripts\\start-xampp.ps1 and open http://127.0.0.1:8080\n";
} catch(Throwable $e) {fwrite(STDERR,"Installation stopped: ".$e->getMessage()."\nNo destructive reset was requested. Correct the setting and rerun.\n");exit(1);}
