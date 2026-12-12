<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/environment.php';
require_once dirname(__DIR__) . '/app/database-connection.php';
loadAppEnvironment();

function promptValue(string $label): string {
    fwrite(STDOUT,$label);
    $value=fgets(STDIN);
    if ($value===false) throw new RuntimeException('Não foi possível ler os dados informados.');
    return trim($value);
}

function promptSecret(string $label): string {
    fwrite(STDOUT,$label);
    if (PHP_OS_FAMILY==='Windows') {
        $script='$chars=New-Object "System.Collections.Generic.List[char]";while($true){$key=[Console]::ReadKey($true);if($key.Key -eq [ConsoleKey]::Enter){break};if($key.Key -eq [ConsoleKey]::Backspace){if($chars.Count -gt 0){$chars.RemoveAt($chars.Count-1)};continue};if($key.KeyChar -ne [char]0){$chars.Add($key.KeyChar)}};$plain=-join $chars.ToArray();[Console]::Out.Write($plain)';
        $process=proc_open(['powershell.exe','-NoProfile','-Command',$script],[0=>STDIN,1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($process)) throw new RuntimeException('Não foi possível abrir a entrada segura de senha do Windows.');
        $value=stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status=proc_close($process);
        fwrite(STDOUT,PHP_EOL);
        if ($status!==0 || !is_string($value)) throw new RuntimeException('Não foi possível ler a senha sem exibi-la.');
        return rtrim($value,"\r\n");
    }

    $process=proc_open(['stty','-echo'],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
    if (!is_resource($process) || proc_close($process)!==0) throw new RuntimeException('A entrada segura precisa de um terminal interativo.');
    try {
        $value=fgets(STDIN);
    } finally {
        $process=proc_open(['stty','echo'],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if (is_resource($process)) proc_close($process);
        fwrite(STDOUT,PHP_EOL);
    }
    if ($value===false) throw new RuntimeException('Não foi possível ler a senha informada.');
    return rtrim($value,"\r\n");
}

function createFirstAdmin(): void {
    $dsn=trim((string)getenv('ALANCHES_DATABASE_DSN'));
    if ($dsn==='') {
        if (getenv('ALANCHES_LOCAL_HTTP')!=='1') {
            throw new RuntimeException('Configure ALANCHES_DATABASE_DSN no ambiente do servidor antes de provisionar a conta.');
        }
        $dsn='sqlite:' . dirname(__DIR__) . '/database/alanches.sqlite';
    }
    $username=getenv('ALANCHES_DATABASE_USER');
    $password=getenv('ALANCHES_DATABASE_PASSWORD');
    $pdo=openConfiguredDatabase($dsn,$username===false?null:$username,$password===false?null:$password);
    $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    $lockHandle=null;
    $mysqlLockName='';
    if ($driver==='mysql') {
        $mysqlLockName='alanches-first-admin-'.substr(hash('sha256',$dsn),0,32);
        $lock=$pdo->prepare('SELECT GET_LOCK(?,10)');
        $lock->execute([$mysqlLockName]);
        if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('Não foi possível obter o bloqueio de provisionamento no banco.');
    } elseif ($driver==='sqlite') {
        $lockPath=sys_get_temp_dir().DIRECTORY_SEPARATOR.'alanches-first-admin-'.hash('sha256',$dsn).'.lock';
        $lockHandle=fopen($lockPath,'c');
        if ($lockHandle===false || !flock($lockHandle,LOCK_EX)) throw new RuntimeException('Não foi possível bloquear o provisionamento local.');
    } else {
        throw new RuntimeException('Use MySQL ou SQLite para provisionar a primeira conta.');
    }

    try {
        try {
            $count=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE admin_role='owner'")->fetchColumn();
        } catch (PDOException $error) {
            throw new RuntimeException('O banco ainda não foi inicializado. Abra o site uma vez e execute novamente.',0,$error);
        }
        if ($count>0) throw new RuntimeException('Já existe um administrador principal. A primeira conta só pode ser provisionada uma vez.');
        if (!defined('PASSWORD_ARGON2ID')) throw new RuntimeException('Este PHP precisa ter suporte a Argon2id para criar a conta com segurança.');

        $name=promptValue('Nome completo: ');
        $email=strtolower(promptValue('E-mail: '));
        $username=strtolower(promptValue('Nome de usuário (3 a 30 caracteres): '));
        if ((function_exists('mb_strlen')?mb_strlen($name):strlen($name))<2 || (function_exists('mb_strlen')?mb_strlen($name):strlen($name))>80) {
            throw new RuntimeException('Informe um nome com 2 a 80 caracteres.');
        }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new RuntimeException('Informe um e-mail válido.');
        if (!preg_match('/^[a-z0-9._-]{3,30}$/D',$username)) throw new RuntimeException('Use de 3 a 30 caracteres: letras, números, ponto, hífen ou sublinhado.');
        $password=promptSecret('Senha (mínimo 12 caracteres; não será exibida): ');
        $confirmation=promptSecret('Confirme a senha: ');
        if (strlen($password)<12 || strlen($password)>256) throw new RuntimeException('Use uma senha entre 12 e 256 caracteres.');
        if (!hash_equals($password,$confirmation)) throw new RuntimeException('As senhas não coincidem.');

        $pdo->beginTransaction();
        $claimSetup=$pdo->prepare('UPDATE admin_setup_state SET completed_at=CURRENT_TIMESTAMP WHERE id=1 AND completed_at IS NULL');
        $claimSetup->execute();
        if ($claimSetup->rowCount()!==1) throw new RuntimeException('A configuração inicial já foi concluída.');
        $count=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE admin_role='owner'")->fetchColumn();
        if ($count>0) throw new RuntimeException('Já existe um administrador principal. Nenhuma conta foi criada.');
        $insert=$pdo->prepare("INSERT INTO admin_users(email,username,name,password_hash,active,approval_status,admin_role) VALUES(?,?,?,?,1,'approved','owner')");
        $insert->execute([$email,$username,$name,password_hash($password,PASSWORD_ARGON2ID)]);
        $details=json_encode(['email'=>$email,'username'=>$username,'name'=>$name],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $audit=$pdo->prepare('INSERT INTO audit_log(admin_id,action,details,ip_address,user_agent) VALUES(NULL,?,?,?,?)');
        $audit->execute(['initial_admin_created',(string)$details,'CLI','CLI']);
        $pdo->commit();
        fwrite(STDOUT,'Conta administrativa criada para '.$email.'. Ative MFA ao entrar.' . PHP_EOL);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    } finally {
        if ($driver==='mysql' && $mysqlLockName!=='') {
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$mysqlLockName]);
        }
        if (is_resource($lockHandle)) {
            flock($lockHandle,LOCK_UN);
            fclose($lockHandle);
        }
    }
}

try {
    createFirstAdmin();
} catch (Throwable $error) {
    fwrite(STDERR,'Erro: '.$error->getMessage().PHP_EOL);
    exit(1);
}
