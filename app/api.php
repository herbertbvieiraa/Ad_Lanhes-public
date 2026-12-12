<?php
declare(strict_types=1);

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $value): int {
        return strlen($value);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $value, int $start, ?int $length=null): string {
        return $length===null ? substr($value,$start) : substr($value,$start,$length);
    }
}

require_once __DIR__ . '/environment.php';
loadAppEnvironment();
require_once __DIR__ . '/database-connection.php';

$action=(string)($_GET['action']??'');
$publicCatalogRequest=$action==='products'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET';
$catalogCacheable=$publicCatalogRequest&&!isset($_GET['fresh']);
$skipRequestMaintenance=in_array($action,['products','auth-me','customer-auth-me','delivery-auth-me'],true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: '.($catalogCacheable?'public, max-age=0, s-maxage=10, stale-while-revalidate=20':'no-store'));
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
// HTTPS Preview is cross-site framed; local HTTP remains an explicit development exception.
$secureCookie = getenv('ALANCHES_LOCAL_HTTP') !== '1';

function configureSessionStorage(): void {
    $redisUrl=trim((string)getenv('ALANCHES_REDIS_URL'));
    if ($redisUrl==='') {
        if (getenv('VERCEL')==='1'||getenv('ALANCHES_REQUIRE_SHARED_SESSIONS')==='1') {
            throw new RuntimeException('Configure ALANCHES_REDIS_URL para armazenar as sessões fora do container.');
        }
        return;
    }
    if (!extension_loaded('redis')) throw new RuntimeException('Habilite a extensão Redis do PHP para usar sessões compartilhadas.');
    $parts=parse_url($redisUrl);
    if (!is_array($parts)||empty($parts['host'])||!in_array(strtolower((string)($parts['scheme']??'')),['redis','rediss'],true)
        ||isset($parts['query'])||isset($parts['fragment'])) {
        throw new RuntimeException('ALANCHES_REDIS_URL precisa ser uma URL redis:// ou rediss:// válida.');
    }
    $host=(string)$parts['host'];
    if (str_contains($host,':')) $host='['.$host.']';
    $port=(int)($parts['port']??6379);
    if ($port<1||$port>65535) throw new RuntimeException('A porta configurada para Redis é inválida.');
    $database=trim((string)($parts['path']??''),'/');
    if ($database!==''&&!ctype_digit($database)) throw new RuntimeException('O caminho da URL Redis deve conter apenas o número do banco.');
    if (isset($parts['user'])&&$parts['user']!==''&&!isset($parts['pass'])) {
        throw new RuntimeException('ALANCHES_REDIS_URL precisa incluir a senha do usuário Redis.');
    }
    $options=[];
    if (isset($parts['user'])&&$parts['user']!=='') {
        $options[]='auth[]='.rawurlencode(rawurldecode((string)$parts['user']));
        if (isset($parts['pass'])) $options[]='auth[]='.rawurlencode(rawurldecode((string)$parts['pass']));
    } elseif (isset($parts['pass'])) {
        $options[]='auth='.rawurlencode(rawurldecode((string)$parts['pass']));
    }
    if ($database!=='') $options[]='database='.rawurlencode($database);
    $options[]='prefix=alanches:session:';
    $options[]='timeout=2.5';
    $options[]='read_timeout=2.5';
    if (strtolower((string)$parts['scheme'])==='rediss') {
        $options[]='ssl[verify_peer]=1';
        $options[]='ssl[verify_peer_name]=1';
    }
    $scheme=strtolower((string)$parts['scheme'])==='rediss'?'tls':'tcp';
    if (ini_set('session.save_handler','redis')===false) {
        throw new RuntimeException('Não foi possível ativar o armazenamento de sessões Redis.');
    }
    if (ini_set('session.save_path',$scheme.'://'.$host.':'.$port.'?'.implode('&',$options))===false) {
        throw new RuntimeException('Não foi possível configurar o armazenamento de sessões Redis.');
    }
    foreach ([
        'redis.session.locking_enabled'=>'1',
        'redis.session.lock_expire'=>'60',
        'redis.session.lock_wait_time'=>'50000',
        'redis.session.lock_retries'=>'200',
    ] as $setting=>$value) {
        if (ini_set($setting,$value)===false) throw new RuntimeException('Não foi possível ativar o bloqueio seguro das sessões Redis.');
    }
    ini_set('session.gc_maxlifetime','28800');
}

ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('webdev_app_session');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secureCookie,'httponly'=>true,'samesite'=>$secureCookie?'None':'Lax']);
if(!$publicCatalogRequest){
    try {
        configureSessionStorage();
    } catch (RuntimeException $error) {
        error_log('[A Lanches] Session storage configuration failed: '.$error->getMessage());
        http_response_code(503);
        echo json_encode(['error'=>'O armazenamento de sessão não está configurado corretamente.']);
        exit;
    }
    if (!session_start()) {
        error_log('[A Lanches] Session storage could not start.');
        http_response_code(503);
        echo json_encode(['error'=>'Não foi possível iniciar a sessão. Tente novamente.']);
        exit;
    }
}

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}


function adminPermissionMap(array $user): array {
    if (($user['admin_role']??'')==='owner') return ['orders'=>true,'products'=>true,'delivery'=>true];
    return [
        'orders'=>(bool)($user['can_manage_orders']??false),
        'products'=>(bool)($user['can_manage_products']??false),
        'delivery'=>(bool)($user['can_manage_delivery']??false),
    ];
}
function adminHasPermission(string $permission): bool {
    if (($_SESSION['admin']['role']??'')==='owner') return true;
    return !empty($_SESSION['admin']['permissions'][$permission]);
}
function requireAdminPermission(string $permission): void {
    if (!adminHasPermission($permission)) respond(['error'=>'Sua conta não tem permissão para este módulo.'],403);
}
function adminAllowed(): bool {
    if (empty($_SESSION['admin']) || !is_array($_SESSION['admin'])) return false;
    $now=time();
    $idle=(int)($_SESSION['admin_last_activity']??0);
    $issued=(int)($_SESSION['admin_issued_at']??0);
    if (($idle>0 && $now-$idle>1800) || ($issued>0 && $now-$issued>28800)) {
        $_SESSION=[];
        return false;
    }
    // Database checks revoke sessions immediately after password changes or account deactivation.
    if (!isset($GLOBALS['pdo'])) return false;
    $stmt=$GLOBALS['pdo']->prepare('SELECT active,approval_status,session_version,admin_role,name,avatar_data,can_manage_orders,can_manage_products,can_manage_delivery FROM admin_users WHERE id=?');
    $stmt->execute([(int)$_SESSION['admin']['id']]);
    $current=$stmt->fetch();
    if (!$current || !(bool)$current['active'] || $current['approval_status']!=='approved') {
        $_SESSION=[];
        return false;
    }
    if ((int)($current['session_version']??0)!==(int)($_SESSION['admin_session_version']??0)) {
        $_SESSION=[];
        return false;
    }
    $_SESSION['admin']['role']=(string)$current['admin_role'];
    $_SESSION['admin']['name']=(string)$current['name'];
    $_SESSION['admin']['avatar_data']=(string)($current['avatar_data']??'');
    $_SESSION['admin']['permissions']=adminPermissionMap($current);
    $_SESSION['admin_last_activity']=$now;
    return true;
}
function clearDeliverySession(): void {
    unset($_SESSION['delivery'],$_SESSION['delivery_issued_at'],$_SESSION['delivery_last_activity'],$_SESSION['delivery_session_version']);
}
function deliveryAllowed(PDO $pdo): bool {
    if (empty($_SESSION['delivery']) || !is_array($_SESSION['delivery'])) return false;
    $now=time();
    $idle=(int)($_SESSION['delivery_last_activity']??0);
    $issued=(int)($_SESSION['delivery_issued_at']??0);
    if (($idle>0 && $now-$idle>1800) || ($issued>0 && $now-$issued>28800)) {
        clearDeliverySession();
        return false;
    }
    $stmt=$pdo->prepare('SELECT active,session_version,name,avatar_data FROM delivery_users WHERE id=?');
    $stmt->execute([(int)($_SESSION['delivery']['id']??0)]);
    $current=$stmt->fetch();
    if (!$current || !(bool)$current['active'] || (int)$current['session_version']!==(int)($_SESSION['delivery_session_version']??-1)) {
        clearDeliverySession();
        return false;
    }
    $_SESSION['delivery']['name']=(string)$current['name'];
    $_SESSION['delivery']['avatar_data']=(string)($current['avatar_data']??'');
    $_SESSION['delivery_last_activity']=$now;
    return true;
}
function requireDelivery(PDO $pdo): array {
    if (!deliveryAllowed($pdo)) respond(['error'=>'Entre na conta de entregador para continuar.','login_required'=>true],401);
    return $_SESSION['delivery'];
}
function startDeliverySession(array $user): void {
    $_SESSION=[];
    session_regenerate_id(true);
    $now=time();
    $_SESSION['delivery_issued_at']=$now;
    $_SESSION['delivery_last_activity']=$now;
    $_SESSION['delivery_session_version']=(int)$user['session_version'];
    $_SESSION['delivery']=['id'=>(int)$user['id'],'email'=>(string)$user['email'],'name'=>(string)$user['name'],'avatar_data'=>(string)($user['avatar_data']??'')];
}
function requireAdmin(): void {
    if (!adminAllowed()) respond(['error'=>'Acesso administrativo requer login autorizado.','login_required'=>true],401);
}
function requireAdminOwner(): void {
    requireAdmin();
    if (($_SESSION['admin']['role']??'')!=='owner') respond(['error'=>'Somente o administrador principal pode gerenciar esta área.'],403);
}
function clearCustomerSession(): void {
    unset($_SESSION['customer'],$_SESSION['customer_issued_at'],$_SESSION['customer_last_activity'],$_SESSION['customer_session_version']);
}
function customerCurrentUser(PDO $pdo): ?array {
    if (empty($_SESSION['customer']) || !is_array($_SESSION['customer'])) return null;
    $now=time();
    $idle=(int)($_SESSION['customer_last_activity']??0);
    $issued=(int)($_SESSION['customer_issued_at']??0);
    if (($idle>0 && $now-$idle>1800) || ($issued>0 && $now-$issued>28800)) {
        clearCustomerSession();
        return null;
    }
    $stmt=$pdo->prepare("SELECT id,email,name,phone,session_version FROM customers WHERE id=? AND email IS NOT NULL AND email<>'' AND password_hash IS NOT NULL AND password_hash<>''");
    $stmt->execute([(int)($_SESSION['customer']['id']??0)]);
    $customer=$stmt->fetch();
    if (!$customer || (int)$customer['session_version']!==(int)($_SESSION['customer_session_version']??-1)) {
        clearCustomerSession();
        return null;
    }
    $_SESSION['customer_last_activity']=$now;
    return ['id'=>(int)$customer['id'],'email'=>(string)$customer['email'],'name'=>(string)$customer['name'],'phone'=>(string)$customer['phone']];
}
function requireCustomer(PDO $pdo): array {
    $customer=customerCurrentUser($pdo);
    if (!$customer) respond(['error'=>'Entre na sua conta para continuar.','login_required'=>true],401);
    return $customer;
}
function startCustomerSession(array $customer): void {
    $_SESSION=[];
    session_regenerate_id(true);
    $now=time();
    $_SESSION['customer_issued_at']=$now;
    $_SESSION['customer_last_activity']=$now;
    $_SESSION['customer_session_version']=(int)$customer['session_version'];
    $_SESSION['customer']=['id'=>(int)$customer['id']];
}
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token']=bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf_token'];
}
function requireCsrf(): void {
    $token=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');
    if ($token=== '' || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'],$token)) {
        respond(['error'=>'Sessão expirada. Atualize a página e tente novamente.'],419);
    }
}
function validUsername(string $username): bool {
    return (bool)preg_match('/^[a-z0-9._-]{3,30}$/D',strtolower(trim($username)));
}
function normalizeAvatarData(mixed $value): string {
    if($value===null||$value==='')return '';
    if(!is_string($value)||strlen($value)>88000||!preg_match('/^data:image\/jpeg;base64,([A-Za-z0-9+\/]+={0,2})$/D',$value,$matches)){
        respond(['error'=>'Envie uma foto JPG válida, com até 5 MB antes do recorte.'],422);
    }
    $binary=base64_decode($matches[1],true);
    if($binary===false||strlen($binary)>65000||strlen($binary)<4||substr($binary,0,3)!=="\xFF\xD8\xFF"||substr($binary,-2)!=="\xFF\xD9"){
        respond(['error'=>'A foto do perfil é inválida ou ficou muito grande após o recorte.'],422);
    }
    return $value;
}
function adminLogin(PDO $pdo, string $identifier, string $password): array {
    $identifier=strtolower(trim($identifier));
    if ($identifier === '' || $password === '') return [];
    if (strlen($password)>256) return [];
    $stmt=$pdo->prepare('SELECT id,email,username,name,avatar_data,password_hash,active,approval_status,totp_secret,totp_enabled,session_version,admin_role,can_manage_orders,can_manage_products,can_manage_delivery FROM admin_users WHERE lower(email)=? OR lower(username)=? LIMIT 1');
    $stmt->execute([$identifier,$identifier]);
    $user=$stmt->fetch();
    $passwordMatches=$user?password_verify($password,(string)$user['password_hash']):false;
    if (!$user) password_hash($password,PASSWORD_ARGON2ID);
    if (!$user || !(bool)$user['active'] || $user['approval_status']!=='approved' || !$passwordMatches) return [];
    return ['id'=>(int)$user['id'],'email'=>(string)$user['email'],'username'=>(string)($user['username']??''),'name'=>(string)$user['name'],'avatar_data'=>(string)($user['avatar_data']??''),'role'=>(string)$user['admin_role'],'permissions'=>adminPermissionMap($user),'totp_enabled'=>(bool)$user['totp_enabled'],'totp_secret'=>(string)$user['totp_secret'],'session_version'=>(int)$user['session_version']];
}
function deliveryLogin(PDO $pdo, string $identifier, string $password): array {
    $identifier=strtolower(trim($identifier));
    if ($identifier === '' || $password === '') return [];
    if (strlen($password)>256) return [];
    $stmt=$pdo->prepare('SELECT id,email,username,name,avatar_data,password_hash,active,session_version FROM delivery_users WHERE lower(email)=? OR lower(username)=? LIMIT 1');
    $stmt->execute([$identifier,$identifier]);
    $user=$stmt->fetch();
    $passwordMatches=$user?password_verify($password,(string)$user['password_hash']):false;
    if (!$user) password_hash($password,PASSWORD_ARGON2ID);
    if (!$user || !(bool)$user['active'] || !$passwordMatches) return [];
    return ['id'=>(int)$user['id'],'email'=>(string)$user['email'],'username'=>(string)$user['username'],'name'=>(string)$user['name'],'avatar_data'=>(string)($user['avatar_data']??''),'session_version'=>(int)$user['session_version']];
}
function publicBaseUrl(): string {
    $base=trim((string)getenv('PUBLIC_BASE_URL'));
    $parts=parse_url($base);
    if ($base===''||!is_array($parts)||empty($parts['host'])||!in_array(strtolower((string)($parts['scheme']??'')),['https','http'],true)
        ||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])) {
        throw new RuntimeException('Configure PUBLIC_BASE_URL com o endereço HTTPS público.');
    }
    $scheme=strtolower((string)$parts['scheme']);
    $host=strtolower((string)$parts['host']);
    if ($scheme!=='https'&&!(getenv('ALANCHES_LOCAL_HTTP')==='1'&&in_array($host,['localhost','127.0.0.1','::1'],true))) {
        throw new RuntimeException('Este fluxo exige um endereço HTTPS público.');
    }
    return rtrim($base,'/');
}
function sendRecoveryEmail(string $recipient, string $name, string $url): void {
    $username=trim((string)getenv('ALANCHES_GMAIL_USERNAME'));
    $password=preg_replace('/\s+/','',trim((string)getenv('ALANCHES_GMAIL_APP_PASSWORD')))??'';
    $from=trim((string)getenv('ALANCHES_MAIL_FROM'));
    if ($from==='') $from=$username;
    if ($username===''||$password===''||!filter_var($username,FILTER_VALIDATE_EMAIL)||!filter_var($from,FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Configure ALANCHES_GMAIL_USERNAME, ALANCHES_GMAIL_APP_PASSWORD e ALANCHES_MAIL_FROM no servidor.');
    }
    if (!function_exists('curl_init')) throw new RuntimeException('A extensão cURL do PHP é necessária para enviar e-mails.');
    $safeName=trim(preg_replace('/[\r\n\x00-\x1f\x7f]/','',$name)??'');
    $body="Olá {$safeName},\r\n\r\nRecebemos um pedido para redefinir a senha da sua conta AD LANCHES.\r\nUse este link em até 60 minutos e apenas uma vez:\r\n{$url}\r\n\r\nSe você não solicitou a redefinição, ignore esta mensagem.\r\n";
    $message='Date: '.gmdate('D, d M Y H:i:s').' +0000'."\r\n"
        .'From: AD LANCHES <'.$from.'>'."\r\n"
        .'To: <'.$recipient.'>'."\r\n"
        .'Subject: =?UTF-8?B?'.base64_encode('Redefinir senha - AD LANCHES')."?=\r\n"
        ."MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        .rtrim(chunk_split(base64_encode($body),76,"\r\n"))."\r\n";
    $offset=0;
    $curl=curl_init('smtps://smtp.gmail.com:465');
    if ($curl===false) throw new RuntimeException('Não foi possível iniciar o envio do e-mail.');
    curl_setopt_array($curl,[
        CURLOPT_USERNAME=>$username,
        CURLOPT_PASSWORD=>$password,
        CURLOPT_MAIL_FROM=>$from,
        CURLOPT_MAIL_RCPT=>[$recipient],
        CURLOPT_UPLOAD=>true,
        CURLOPT_INFILESIZE=>strlen($message),
        CURLOPT_READFUNCTION=>static function($handle,$stream,int $length) use ($message,&$offset): string {
            $chunk=substr($message,$offset,$length);
            $offset+=strlen($chunk);
            return $chunk;
        },
        CURLOPT_CONNECTTIMEOUT=>8,
        CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_RETURNTRANSFER=>true,
    ]);
    $result=curl_exec($curl);
    $curlError=curl_error($curl);
    $responseCode=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($result===false||($responseCode!==0&&($responseCode<200||$responseCode>=300))) {
        error_log('[A Lanches] Gmail SMTP recovery delivery failed: '.($curlError!==''?$curlError:'SMTP response '.$responseCode));
        throw new RuntimeException('O Gmail não conseguiu enviar o e-mail de recuperação. Tente novamente mais tarde.');
    }
}

function clientIp(): string {
    $ip=trim((string)($_SERVER['REMOTE_ADDR']??''));
    return filter_var($ip,FILTER_VALIDATE_IP) ? $ip : 'unknown';
}
function whatsappWebhookAuthorized(): bool {
    $configured=trim((string)getenv('WHATSAPP_WEBHOOK_TOKEN'));
    if(strlen($configured)<32)return false;
    $header=(string)($_SERVER['HTTP_X_WEBHOOK_TOKEN']??$_SERVER['HTTP_AUTHORIZATION']??'');
    $header=str_starts_with(strtolower($header),'bearer ') ? trim(substr($header,7)) : trim($header);
    return $header!==''&&hash_equals($configured,$header);
}
function loginAttemptBlocked(PDO $pdo, string $email): bool {
    $email=strtolower(trim($email));
    $ip=clientIp();
    $cutoff=gmdate('Y-m-d H:i:s',time()-900);
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE successful=0 AND created_at>=? AND (lower(email)=? OR ip_address=?)');
    $stmt->execute([$cutoff,$email,$ip]);
    return (int)$stmt->fetchColumn()>=5;
}
function cleanupLoginAttempts(PDO $pdo): void {
    $cutoff=gmdate('Y-m-d H:i:s',time()-2592000);
    $pdo->prepare('DELETE FROM login_attempts WHERE created_at<?')->execute([$cutoff]);
}
function customerLoginAttemptBlocked(PDO $pdo, string $email): bool {
    $cutoff=gmdate('Y-m-d H:i:s',time()-900);
    $emailKey=hash('sha256',mb_substr(strtolower(trim($email)),0,254));
    $clientKey=hash('sha256',clientIp());
    $stmt=$pdo->prepare('SELECT SUM(CASE WHEN email_key=? THEN 1 ELSE 0 END),SUM(CASE WHEN client_key=? THEN 1 ELSE 0 END) FROM customer_login_attempts WHERE successful=0 AND created_at>=? AND (email_key=? OR client_key=?)');
    $stmt->execute([$emailKey,$clientKey,$cutoff,$emailKey,$clientKey]);
    $counts=$stmt->fetch(PDO::FETCH_NUM);
    return (int)($counts[0]??0)>=5||(int)($counts[1]??0)>=20;
}
function cleanupCustomerLoginAttempts(PDO $pdo): void {
    $cutoff=gmdate('Y-m-d H:i:s',time()-2592000);
    $pdo->prepare('DELETE FROM customer_login_attempts WHERE created_at<?')->execute([$cutoff]);
}
function recordCustomerLoginAttempt(PDO $pdo, string $email, bool $successful): void {
    $emailKey=hash('sha256',mb_substr(strtolower(trim($email)),0,254));
    $clientKey=hash('sha256',clientIp());
    $stmt=$pdo->prepare('INSERT INTO customer_login_attempts(email_key,client_key,successful) VALUES(?,?,?)');
    $stmt->execute([$emailKey,$clientKey,$successful?1:0]);
}
function publicRequestRateLimited(PDO $pdo, string $endpoint, int $limit, int $windowSeconds): bool {
    $clientKey=hash('sha256',clientIp());
    $cutoff=gmdate('Y-m-d H:i:s',time()-$windowSeconds);
    $stmt=$pdo->prepare('INSERT INTO api_rate_limits(endpoint,client_key)
        SELECT ?,? WHERE (SELECT COUNT(*) FROM api_rate_limits WHERE endpoint=? AND client_key=? AND created_at>=?)<?');
    $stmt->execute([$endpoint,$clientKey,$endpoint,$clientKey,$cutoff,$limit]);
    $limited=$stmt->rowCount()===0;
    $cleanupCutoff=gmdate('Y-m-d H:i:s',time()-3600);
    $pdo->prepare('DELETE FROM api_rate_limits WHERE created_at<?')->execute([$cleanupCutoff]);
    return $limited;
}
function paymentReturnUrl(string $code): string {
    $base=trim((string)getenv('PUBLIC_BASE_URL'));
    $parts=parse_url($base);
    if($base===''||!is_array($parts)||empty($parts['host'])||!in_array(strtolower((string)($parts['scheme']??'')),['https','http'],true)
        ||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))return '';
    $scheme=strtolower((string)$parts['scheme']);
    $host=strtolower((string)$parts['host']);
    $isLocal=in_array($host,['localhost','127.0.0.1','::1'],true);
    if($scheme!=='https'&&!(getenv('ALANCHES_LOCAL_HTTP')==='1'&&$scheme==='http'&&$isLocal))return '';
    return rtrim($base,'/').'/?payment=return&code='.rawurlencode($code);
}
function applyExpiredDataRetention(PDO $pdo): int {
    $pdo->beginTransaction();
    $stmt=$pdo->prepare("SELECT id FROM customers
        WHERE data_retention_until IS NOT NULL AND data_retention_until<=CURRENT_TIMESTAMP
        AND (
            email IS NOT NULL OR password_hash IS NOT NULL OR name<>'Cliente removido' OR phone<>'[removido]'
            OR (address IS NOT NULL AND address<>'[removido]')
            OR EXISTS (
                SELECT 1 FROM orders o
                WHERE o.customer_id=customers.id
                AND (
                    o.address IS NOT NULL
                    OR (o.notes IS NOT NULL AND o.notes<>'[conteudo removido]')
                    OR EXISTS (
                        SELECT 1 FROM cancellations c
                        WHERE c.order_id=o.id
                        AND (c.details<>'[conteudo removido]' OR c.ip_address<>'' OR c.user_agent<>'')
                    )
                )
            )
        )");
    $stmt->execute();
    $rows=$stmt->fetchAll();
    foreach($rows as $row){
        $customerId=(int)$row['id'];
        $pdo->prepare("UPDATE customers SET name='Cliente removido',phone='[removido]',address='[removido]',email=NULL,password_hash=NULL,session_version=session_version+1,consent_given=0,consented_at=NULL WHERE id=?")->execute([$customerId]);
        $pdo->prepare("UPDATE orders SET address=NULL,notes='[conteudo removido]' WHERE customer_id=?")->execute([$customerId]);
        $pdo->prepare("UPDATE cancellations SET details='[conteudo removido]',ip_address='',user_agent='' WHERE order_id IN (SELECT id FROM orders WHERE customer_id=?)")->execute([$customerId]);
    }
    $pdo->commit();
    return count($rows);
}
function audit(PDO $pdo, ?int $adminId, string $action, array $details=[]): void {
    $stmt=$pdo->prepare('INSERT INTO audit_log(admin_id,action,details,ip_address,user_agent) VALUES(?,?,?,?,?)');
    $stmt->execute([$adminId,$action,mb_substr(json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),0,4000),clientIp(),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,300)]);
}
function base32Decode(string $secret): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret=strtoupper(preg_replace('/[^A-Z2-7]/','',$secret));
    $buffer=0;$bits=0;$bytes='';
    for($i=0;$i<strlen($secret);$i++){
        $value=strpos($alphabet,$secret[$i]);
        if($value===false) continue;
        $buffer=($buffer<<5)|$value;$bits+=5;
        if($bits>=8){$bits-=8;$bytes.=chr(($buffer>>$bits)&0xff);}
    }
    return $bytes;
}
function totpVerify(string $secret,string $code): bool {
    $code=preg_replace('/[^0-9]/','',$code);
    if(!preg_match('/^[0-9]{6}$/',$code)) return false;
    $time=floor(time()/30);
    $key=base32Decode($secret);
    if($key==='') return false;
    for($window=-1;$window<=1;$window++){
        $counter=$time+$window;
        $pack=pack('N*',0,$counter);
        $hash=hash_hmac('sha1',$pack,$key,true);
        $offset=ord($hash[strlen($hash)-1])&0xf;
        $binary=((ord($hash[$offset])&0x7f)<<24)|((ord($hash[$offset+1])&0xff)<<16)|((ord($hash[$offset+2])&0xff)<<8)|(ord($hash[$offset+3])&0xff);
        $otp=(string)($binary%1000000);
        if(hash_equals(str_pad($otp,6,'0',STR_PAD_LEFT),$code)) return true;
    }
    return false;
}
function totpSecret(int $bytes=20): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $raw=random_bytes($bytes);
    $result='';
    $buffer=0;$bits=0;
    foreach(str_split($raw) as $char){
        $buffer=($buffer<<8)|ord($char);$bits+=8;
        while($bits>=5){$bits-=5;$result.=$alphabet[($buffer>>$bits)&31];}
    }
    if($bits>0)$result.=$alphabet[($buffer<<(5-$bits))&31];
    return $result;
}

function recordCancellation(PDO $pdo, int $orderId, string $reason, string $details, string $cancelledBy): bool {
    $allowedReasons=['mudanca_plano','pedido_errado','demora','pagamento','outro','administracao','sistema'];
    if(!in_array($reason,$allowedReasons,true))$reason='outro';
    $details=mb_substr(trim($details),0,240);
    $now=date('Y-m-d H:i:s');
    $update=$pdo->prepare("UPDATE orders SET status='Cancelado',canceled_at=?,cancellation_reason=?,cancelled_by=? WHERE id=? AND status IN ('Recebido','Preparando','Saiu para entrega','Pronto para retirada')");
    $update
        ->execute([$now,$reason,$cancelledBy,$orderId]);
    if($update->rowCount()!==1)return false;
    $pdo->prepare("INSERT INTO cancellations(order_id,reason,details,cancelled_by,ip_address,user_agent) VALUES(?,?,?,?,?,?)")
        ->execute([$orderId,$reason,$details,$cancelledBy,clientIp(),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,300)]);
    return true;
}

function productComponentRows(PDO $pdo): array {
    return $pdo->query('SELECT pc.combo_product_id,pc.component_product_id,pc.quantity,p.name,p.is_combo,p.stock_quantity
        FROM product_components pc JOIN products p ON p.id=pc.component_product_id
        ORDER BY pc.combo_product_id,p.name')->fetchAll();
}

function productMenuAvailability(array $products, array $componentRows): array {
    $components=[];
    foreach($componentRows as $component)$components[(int)$component['combo_product_id']][]=$component;
    foreach($products as &$product){
        if(!(int)($product['is_combo']??0)){
            $product['in_stock']=$product['stock_quantity']===null||(int)$product['stock_quantity']>0;
        }else{
            $parts=$components[(int)$product['id']]??[];
            $product['in_stock']=count($parts)>0;
            foreach($parts as $part){
                if($part['stock_quantity']===null||(int)$part['stock_quantity']<(int)$part['quantity']){
                    $product['in_stock']=false;
                    break;
                }
            }
        }
        $product['stock_managed']=$product['stock_quantity']!==null;
        unset($product['stock_quantity']);
    }
    unset($product);
    return $products;
}

function reserveProductStock(PDO $pdo, array $stockDemand): bool {
    $update=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-? WHERE id=? AND stock_quantity IS NOT NULL AND stock_quantity>=?');
    foreach($stockDemand as $productId=>$quantity){
        $update->execute([(int)$quantity,(int)$productId,(int)$quantity]);
        if($update->rowCount()!==1)return false;
    }
    return true;
}

function restoreOrderStock(PDO $pdo, int $orderId): void {
    $stmt=$pdo->prepare('SELECT d.product_id,d.quantity,o.code FROM order_stock_deductions d JOIN orders o ON o.id=d.order_id WHERE d.order_id=? AND d.restored_at IS NULL');
    $stmt->execute([$orderId]);
    $rows=$stmt->fetchAll();
    $restore=$pdo->prepare('UPDATE products SET stock_quantity=COALESCE(stock_quantity,0)+? WHERE id=?');
    $afterStmt=$pdo->prepare('SELECT stock_quantity FROM products WHERE id=?');
    foreach($rows as $row){
        $restore->execute([(int)$row['quantity'],(int)$row['product_id']]);
        if($restore->rowCount()!==1)throw new RuntimeException('Não foi possível devolver uma unidade ao estoque.');
        $afterStmt->execute([(int)$row['product_id']]);
        $afterValue=$afterStmt->fetchColumn();
        if($afterValue===false||$afterValue===null)throw new RuntimeException('O estoque do produto não está disponível para registrar a devolução.');
        $after=(int)$afterValue;
        $before=$after-(int)$row['quantity'];
        recordStockMovement($pdo,(int)$row['product_id'],'order_released',$before,$after,'Estoque devolvido após cancelamento do pedido.',''.$row['code'],'Cancelamento de pedido');
    }
    $pdo->prepare('UPDATE order_stock_deductions SET restored_at=CURRENT_TIMESTAMP WHERE order_id=? AND restored_at IS NULL')->execute([$orderId]);
}

function recordStockMovement(PDO $pdo, int $productId, string $movementType, ?int $quantityBefore, ?int $quantityAfter, string $reason, ?string $orderCode, string $actorName): void {
    $delta=$quantityBefore!==null&&$quantityAfter!==null?$quantityAfter-$quantityBefore:null;
    $stmt=$pdo->prepare('INSERT INTO stock_movements(product_id,product_name,movement_type,quantity_delta,quantity_before,quantity_after,reason,order_code,actor_name) SELECT id,name,?,?,?,?,?,?,? FROM products WHERE id=?');
    $stmt->execute([$movementType,$delta,$quantityBefore,$quantityAfter,$reason,$orderCode,$actorName,$productId]);
    if($stmt->rowCount()!==1)throw new RuntimeException('Não foi possível registrar a movimentação de estoque.');
}

function mercadoPagoConfigured(): bool {
    $token=(string)getenv('MERCADO_PAGO_ACCESS_TOKEN');
    return $token!=='';
}
function requestMercadoPagoCancellation(string $paymentId, bool $refund): array {
    if(!ctype_digit($paymentId)||!function_exists('curl_init'))return ['ok'=>false,'http_status'=>0,'status'=>''];
    $url='https://api.mercadopago.com/v1/payments/'.rawurlencode($paymentId).($refund?'/refunds':'');
    $curl=curl_init($url);
    if($curl===false)return ['ok'=>false,'http_status'=>0,'status'=>''];
    $options=[
        CURLOPT_CUSTOMREQUEST=>$refund?'POST':'PUT',
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.(string)getenv('MERCADO_PAGO_ACCESS_TOKEN'),'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_TIMEOUT=>15,
        CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,
    ];
    $options[CURLOPT_POSTFIELDS]=$refund?'{}':json_encode(['status'=>'cancelled']);
    curl_setopt_array($curl,$options);
    $body=curl_exec($curl);
    $httpStatus=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $response=is_string($body)?json_decode($body,true):null;
    $providerStatus=is_array($response)?strtolower((string)($response['status']??'')):'';
    $expectedStatus=$refund?['approved','refunded']:['cancelled'];
    return [
        'ok'=>$httpStatus>=200&&$httpStatus<300&&in_array($providerStatus,$expectedStatus,true),
        'http_status'=>$httpStatus,
        'status'=>$providerStatus,
    ];
}
function settleCancelledPayment(PDO $pdo, array $order, string $code): bool {
    $paymentStatus=(string)$order['payment_status'];
    if($paymentStatus==='Estornado'||$paymentStatus==='Cancelado')return true;
    $provider=(string)($order['provider']??'');
    if($provider==='mercado_pago'){
        $token=trim((string)getenv('MERCADO_PAGO_ACCESS_TOKEN'));
        $paymentId=(string)($order['provider_payment_id']??'');
        $result=$token!==''?requestMercadoPagoCancellation($paymentId,$paymentStatus==='Confirmado'):['ok'=>false,'http_status'=>0,'status'=>''];
        if($result['ok']){
            $finalStatus=$paymentStatus==='Confirmado'?'Estornado':'Cancelado';
            $pdo->prepare('UPDATE payments SET status=?,updated_at=CURRENT_TIMESTAMP WHERE order_id=?')
                ->execute([$finalStatus,(int)$order['id']]);
            audit($pdo,null,$paymentStatus==='Confirmado'?'provider_refund_confirmed':'provider_payment_cancelled',['code'=>$code,'provider_status'=>$result['status']]);
            return true;
        }
        audit($pdo,null,'provider_cancellation_failed',['code'=>$code,'http_status'=>$result['http_status'],'provider_status'=>$result['status']]);
        return false;
    }
    if($paymentStatus==='Confirmado'){
        audit($pdo,null,'manual_refund_required',['code'=>$code]);
        return false;
    }
    $pdo->prepare('UPDATE payments SET status=?,updated_at=CURRENT_TIMESTAMP WHERE order_id=?')
        ->execute(['Cancelado',(int)$order['id']]);
    return true;
}
function mercadoPagoPreference(array $order, array $items, string $successUrl, int $deliveryFeeCents=0, bool $sandbox=false): array {
    $token=(string)getenv('MERCADO_PAGO_ACCESS_TOKEN');
    if($token==='') return [];
    $preferenceItems=array_map(static fn($item)=>[
            'title'=>$item['name'],
            'quantity'=>(int)$item['quantity'],
            'unit_price'=>(float)((int)$item['unit_price_cents']/100),
            'currency_id'=>'BRL',
        ],$items);
    if($deliveryFeeCents>0)$preferenceItems[]=['title'=>'Taxa de entrega','quantity'=>1,'unit_price'=>(float)($deliveryFeeCents/100),'currency_id'=>'BRL'];
    $payload=[
        'external_reference'=>$order['code'],
        'statement_descriptor'=>'A LANCHES',
        'items'=>$preferenceItems,
        'back_urls'=>[
            'success'=>$successUrl,
            'failure'=>$successUrl,
            'pending'=>$successUrl,
        ],
        'auto_return'=>'approved',
        'metadata'=>['order_code'=>$order['code']],
    ];
    $ch=curl_init('https://api.mercadopago.com/checkout/preferences');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json','X-Idempotency-Key: '.$order['code']],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    $data=is_string($body)?json_decode($body,true):[];
    if($status<200||$status>=300||!is_array($data)) return [];
    return $data;
}

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): bool {
    if (!preg_match('/^[a-z0-9_]+$/i',$table)||!preg_match('/^[a-z0-9_]+$/i',$column)) {
        throw new InvalidArgumentException('Nome de coluna inválido na migração.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
        $stmt->execute([$table,$column]);
        if ((int)$stmt->fetchColumn()>0) return false;
    } else {
        $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll();
        foreach ($columns as $item) if ($item['name'] === $column) return false;
    }
    $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
    return true;
}

function ensureIndex(PDO $pdo, string $table, string $index, string $columns): void {
    foreach ([$table,$index] as $identifier) {
        if (!preg_match('/^[a-z0-9_]+$/i',$identifier)) throw new InvalidArgumentException('Nome de índice inválido.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');
        $stmt->execute([$table,$index]);
        if ((int)$stmt->fetchColumn()>0) return;
        $pdo->exec('CREATE INDEX `' . $index . '` ON `' . $table . '` (' . $columns . ')');
        return;
    }
    $indexes=$pdo->query("PRAGMA index_list('" . $table . "')")->fetchAll();
    foreach ($indexes as $item) if ($item['name']===$index) return;
    $pdo->exec('CREATE INDEX "' . $index . '" ON "' . $table . '" (' . $columns . ')');
}

function ensureAdminUsernameIndex(PDO $pdo): void {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');
        $stmt->execute(['admin_users','uq_admin_users_username']);
        if ((int)$stmt->fetchColumn()===0) $pdo->exec('CREATE UNIQUE INDEX uq_admin_users_username ON admin_users(username)');
        return;
    }
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_admin_users_username_ci
        ON admin_users(username COLLATE NOCASE) WHERE username IS NOT NULL AND username<>''");
}

function defaultOpeningSchedule(): array {
    return [
        'mon'=>['enabled'=>false,'open'=>'18:30','close'=>'23:30'],
        'tue'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
        'wed'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
        'thu'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
        'fri'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
        'sat'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
        'sun'=>['enabled'=>true,'open'=>'18:30','close'=>'23:30'],
    ];
}

function parseOpeningSchedule(mixed $value): array {
    if (is_string($value)) {
        $decoded=json_decode($value,true);
        $value=is_array($decoded)?$decoded:[];
    }
    $schedule=defaultOpeningSchedule();
    if (!is_array($value)) return $schedule;
    foreach ($schedule as $day=>$defaults) {
        $entry=$value[$day]??null;
        if (!is_array($entry)) continue;
        $schedule[$day]['enabled']=!empty($entry['enabled']);
        foreach (['open','close'] as $timeKey) {
            $time=(string)($entry[$timeKey]??'');
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time)) {
                $schedule[$day][$timeKey]=$time;
            }
        }
    }
    return $schedule;
}

function validateOpeningSchedule(mixed $value): array {
    if (!is_array($value)) respond(['error'=>'Informe os horários de funcionamento para cada dia.'],422);
    $schedule=[];
    foreach (defaultOpeningSchedule() as $day=>$defaults) {
        $entry=$value[$day]??null;
        if (!is_array($entry)) respond(['error'=>'Revise os horários de funcionamento.'],422);
        $enabled=filter_var($entry['enabled']??false,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        $open=(string)($entry['open']??'');
        $close=(string)($entry['close']??'');
        if ($enabled===null
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$open)
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$close)) {
            respond(['error'=>'Informe horários válidos para cada dia da semana.'],422);
        }
        if ($enabled && (int)str_replace(':','',$close)<=(int)str_replace(':','',$open)) {
            respond(['error'=>'O horário de fechamento deve ser posterior ao de abertura.'],422);
        }
        $schedule[$day]=['enabled'=>$enabled,'open'=>$open,'close'=>$close];
    }
    return $schedule;
}

function formatOpeningHours(array $schedule): string {
    $keys=array_keys(defaultOpeningSchedule());
    $names=['Segunda','Terça','Quarta','Quinta','Sexta','Sábado','Domingo'];
    $groups=[];
    foreach ($keys as $index=>$day) {
        $entry=$schedule[$day]??null;
        if (!is_array($entry)||empty($entry['enabled'])) continue;
        $open=(string)$entry['open'];
        $close=(string)$entry['close'];
        $lastIndex=count($groups)-1;
        if ($lastIndex>=0
            && $groups[$lastIndex]['end']===$index-1
            && $groups[$lastIndex]['open']===$open
            && $groups[$lastIndex]['close']===$close) {
            $groups[$lastIndex]['end']=$index;
        } else {
            $groups[]=['start'=>$index,'end'=>$index,'open'=>$open,'close'=>$close];
        }
    }
    if (!$groups) return 'Fechado todos os dias';
    $formatTime=static function(string $time): string {
        [$hour,$minute]=explode(':',$time);
        return (int)$hour.'h'.($minute==='00'?'':$minute);
    };
    $labels=[];
    foreach ($groups as $group) {
        $dayLabel=$names[$group['start']];
        if ($group['end']>$group['start']) $dayLabel.=' a '.mb_strtolower($names[$group['end']],'UTF-8');
        $labels[]=$dayLabel.' · '.$formatTime($group['open']).' às '.$formatTime($group['close']);
    }
    return implode(' · ',$labels);
}

function storeIsOpenNow(array $schedule): bool {
    $keys=array_keys(defaultOpeningSchedule());
    $now=new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo'));
    $day=$schedule[$keys[(int)$now->format('N')-1]]??null;
    if (!is_array($day)||empty($day['enabled'])) return false;
    $current=(int)$now->format('H')*60+(int)$now->format('i');
    $open=(int)substr((string)$day['open'],0,2)*60+(int)substr((string)$day['open'],3,2);
    $close=(int)substr((string)$day['close'],0,2)*60+(int)substr((string)$day['close'],3,2);
    return $current>=$open&&$current<$close;
}

function database(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dir = dirname(__DIR__) . '/database';
    $dsn=trim((string)getenv('ALANCHES_DATABASE_DSN'));
    if ($dsn==='') {
        if (getenv('ALANCHES_LOCAL_HTTP')!=='1') {
            throw new RuntimeException('Configure ALANCHES_DATABASE_DSN antes de iniciar a aplicação fora do modo local.');
        }
        $dsn='sqlite:' . $dir . '/alanches.sqlite';
    }
    if (str_starts_with($dsn,'sqlite:')&&!is_dir($dir)) mkdir($dir, 0775, true);
    $databaseUser=getenv('ALANCHES_DATABASE_USER');
    $databasePassword=getenv('ALANCHES_DATABASE_PASSWORD');
    $pdo = openConfiguredDatabase($dsn,$databaseUser===false?null:$databaseUser,$databasePassword===false?null:$databasePassword);
    $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if($driver==='mysql'){
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_schema_meta (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, version INT UNSIGNED NOT NULL) ENGINE=InnoDB');
    }elseif($driver==='sqlite'){
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_schema_meta (id INTEGER PRIMARY KEY CHECK(id=1), version INTEGER NOT NULL)');
    }else{
        throw new RuntimeException('O banco configurado não é suportado. Use SQLite ou MySQL/MariaDB.');
    }
    // Increment when adding a new database migration below.
    $currentSchemaVersion=8;
    $versionQuery=$pdo->query('SELECT version FROM app_schema_meta WHERE id=1');
    if((int)$versionQuery->fetchColumn()>=$currentSchemaVersion)return $pdo;

    $schemaLockName='';
    $schemaLockAcquired=false;
    $schemaLockHandle=null;
    if($driver==='mysql'){
        $schemaLockName='alanches-schema-'.substr(hash('sha256',$dsn),0,40);
        $lock=$pdo->prepare('SELECT GET_LOCK(?,30)');
        $lock->execute([$schemaLockName]);
        if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Não foi possível bloquear a atualização do esquema do banco.');
        $schemaLockAcquired=true;
    }else{
        $schemaLockPath=sys_get_temp_dir().DIRECTORY_SEPARATOR.'alanches-schema-'.hash('sha256',$dsn).'.lock';
        $schemaLockHandle=fopen($schemaLockPath,'c');
        if($schemaLockHandle===false)throw new RuntimeException('Não foi possível bloquear a atualização local do esquema.');
        if(!flock($schemaLockHandle,LOCK_EX)){
            fclose($schemaLockHandle);
            throw new RuntimeException('Não foi possível bloquear a atualização local do esquema.');
        }
    }
    try{
    $versionQuery=$pdo->query('SELECT version FROM app_schema_meta WHERE id=1');
    if((int)$versionQuery->fetchColumn()>=$currentSchemaVersion)return $pdo;
    if ($driver==='sqlite') {
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT NOT NULL,
        description TEXT NOT NULL, price_cents INTEGER NOT NULL CHECK(price_cents >= 0),
        active INTEGER NOT NULL DEFAULT 1, is_combo INTEGER NOT NULL DEFAULT 0,
        stock_quantity INTEGER CHECK(stock_quantity IS NULL OR stock_quantity >= 0),
        stock_alert_threshold INTEGER NOT NULL DEFAULT 5 CHECK(stock_alert_threshold >= 0 AND stock_alert_threshold <= 1000000),
        image_url TEXT NOT NULL DEFAULT '', sort_order INTEGER NOT NULL DEFAULT 0
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_components (
        combo_product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
        component_product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
        quantity INTEGER NOT NULL CHECK(quantity > 0),
        PRIMARY KEY (combo_product_id,component_product_id),
        CHECK(combo_product_id <> component_product_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, phone TEXT NOT NULL,
        address TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        consent_given INTEGER NOT NULL DEFAULT 0,
        consented_at TEXT,
        privacy_policy_version TEXT NOT NULL DEFAULT '1.0',
        data_retention_until TEXT,
        email TEXT,
        password_hash TEXT,
        session_version INTEGER NOT NULL DEFAULT 0
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL,
        customer_id INTEGER NOT NULL REFERENCES customers(id),
        fulfillment TEXT NOT NULL CHECK(fulfillment IN ('delivery','pickup')),
        address TEXT, notes TEXT, total_cents INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'Recebido', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        delivery_fee_cents INTEGER NOT NULL DEFAULT 0,
        canceled_at TEXT,
        cancellation_reason TEXT,
        cancelled_by TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
        product_id INTEGER NOT NULL REFERENCES products(id), product_name TEXT NOT NULL,
        quantity INTEGER NOT NULL CHECK(quantity > 0), unit_price_cents INTEGER NOT NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_stock_deductions (
        order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
        product_id INTEGER NOT NULL REFERENCES products(id),
        quantity INTEGER NOT NULL CHECK(quantity > 0),
        restored_at TEXT,
        PRIMARY KEY (order_id,product_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_movements (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
        product_name TEXT NOT NULL,
        movement_type TEXT NOT NULL CHECK(movement_type IN ('initial','manual','control_enabled','control_disabled','order_reserved','order_released')),
        quantity_delta INTEGER,
        quantity_before INTEGER,
        quantity_after INTEGER,
        reason TEXT NOT NULL,
        order_code TEXT,
        actor_name TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
        method TEXT NOT NULL CHECK(method IN ('pix','cartao','dinheiro')),
        pay_on_delivery INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'Aguardando',
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS store_settings (
        id INTEGER PRIMARY KEY CHECK(id = 1), store_name TEXT NOT NULL, tagline TEXT NOT NULL DEFAULT '',
        logo_url TEXT NOT NULL DEFAULT '',
        phone TEXT NOT NULL DEFAULT '', whatsapp_phone TEXT NOT NULL DEFAULT '+55 33 99804-5336', opening_hours TEXT NOT NULL DEFAULT '', opening_schedule TEXT NOT NULL DEFAULT '', is_open INTEGER NOT NULL DEFAULT 1,
        printer_paper_width_mm INTEGER NOT NULL DEFAULT 80, printer_auto_print INTEGER NOT NULL DEFAULT 1,
        delivery_enabled INTEGER NOT NULL DEFAULT 1, pickup_enabled INTEGER NOT NULL DEFAULT 1,
        delivery_fee_cents INTEGER NOT NULL DEFAULT 0, minimum_order_cents INTEGER NOT NULL DEFAULT 0,
        pix_enabled INTEGER NOT NULL DEFAULT 1, card_enabled INTEGER NOT NULL DEFAULT 1,
        pix_key TEXT NOT NULL DEFAULT '', pix_receiver_name TEXT NOT NULL DEFAULT 'AD LANCHES',
        pix_merchant_city TEXT NOT NULL DEFAULT 'BRASIL',
        cash_enabled INTEGER NOT NULL DEFAULT 1, pay_on_delivery_enabled INTEGER NOT NULL DEFAULT 1,
        payment_provider TEXT NOT NULL DEFAULT 'none',
        payment_sandbox INTEGER NOT NULL DEFAULT 1,
        customer_data_retention_days INTEGER NOT NULL DEFAULT 365
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE,
        username TEXT COLLATE NOCASE,
        name TEXT NOT NULL DEFAULT 'Administrador',
        password_hash TEXT NOT NULL,
        active INTEGER NOT NULL DEFAULT 1,
        approval_status TEXT NOT NULL DEFAULT 'approved',
        totp_secret TEXT NOT NULL DEFAULT '',
        totp_enabled INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_setup_state (
        id INTEGER PRIMARY KEY CHECK(id = 1),
        completed_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE,
        username TEXT NOT NULL COLLATE NOCASE UNIQUE,
        name TEXT NOT NULL,
        password_hash TEXT NOT NULL,
        active INTEGER NOT NULL DEFAULT 1,
        session_version INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_deliveries (
        order_id INTEGER PRIMARY KEY REFERENCES orders(id) ON DELETE CASCADE,
        delivery_user_id INTEGER NOT NULL REFERENCES delivery_users(id),
        assigned_by INTEGER NOT NULL REFERENCES admin_users(id),
        assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS account_invites (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        token_hash TEXT NOT NULL UNIQUE,
        account_type TEXT NOT NULL CHECK(account_type IN ('admin','delivery')),
        email TEXT NOT NULL,
        invited_by INTEGER NOT NULL REFERENCES admin_users(id),
        expires_at INTEGER NOT NULL,
        used_at TEXT,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        account_type TEXT NOT NULL CHECK(account_type IN ('admin','delivery')),
        account_id INTEGER NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at INTEGER NOT NULL,
        used_at TEXT,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        admin_id INTEGER,
        action TEXT NOT NULL,
        details TEXT NOT NULL DEFAULT '',
        ip_address TEXT NOT NULL DEFAULT '',
        user_agent TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL,
        ip_address TEXT NOT NULL,
        successful INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email_key TEXT NOT NULL,
        client_key TEXT NOT NULL,
        successful INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        provider_payment_id TEXT,
        order_code TEXT,
        status TEXT NOT NULL,
        payload TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS api_rate_limits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        endpoint TEXT NOT NULL,
        client_key TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS whatsapp_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        provider TEXT NOT NULL DEFAULT '',
        external_id TEXT NOT NULL DEFAULT '',
        sender_phone TEXT NOT NULL DEFAULT '',
        sender_name TEXT NOT NULL DEFAULT '',
        message_text TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'pending',
        payload TEXT NOT NULL DEFAULT '',
        printed_at TEXT,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cancellations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
        reason TEXT NOT NULL,
        details TEXT NOT NULL DEFAULT '',
        cancelled_by TEXT NOT NULL CHECK(cancelled_by IN ('customer','store','system')),
        ip_address TEXT NOT NULL DEFAULT '',
        user_agent TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    } elseif ($driver==='mysql') {
        $schemaPath=dirname(__DIR__) . '/database/schema.mysql.sql';
        $schema=@file_get_contents($schemaPath);
        if (!is_string($schema)) throw new RuntimeException('O esquema MySQL não está disponível.');
        foreach (preg_split('/;\s*(?:\r?\n|$)/',trim($schema)) as $statement) {
            if (trim($statement)!=='') $pdo->exec($statement);
        }
    } else {
        throw new RuntimeException('O banco configurado não é suportado. Use SQLite ou MySQL/MariaDB.');
    }
    // Incremental migrations preserve data already stored in the configured database.
    addColumnIfMissing($pdo, 'store_settings', 'whatsapp_phone', "TEXT NOT NULL DEFAULT '+55 33 99804-5336'");
    addColumnIfMissing($pdo, 'store_settings', 'logo_url', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'products', 'image_url', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'products', 'sort_order', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'products', 'is_combo', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'products', 'stock_quantity', 'INTEGER NULL DEFAULT NULL');
    addColumnIfMissing($pdo, 'products', 'stock_alert_threshold', 'INTEGER NOT NULL DEFAULT 5');
    addColumnIfMissing($pdo, 'orders', 'delivery_fee_cents', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'store_settings', 'payment_provider', "TEXT NOT NULL DEFAULT 'none'");
    addColumnIfMissing($pdo, 'store_settings', 'payment_sandbox', 'INTEGER NOT NULL DEFAULT 1');
    $pixKeyDefinition=$driver==='mysql'?"VARCHAR(77) NOT NULL DEFAULT ''":"TEXT NOT NULL DEFAULT ''";
    $pixNameDefinition=$driver==='mysql'?"VARCHAR(25) NOT NULL DEFAULT 'AD LANCHES'":"TEXT NOT NULL DEFAULT 'AD LANCHES'";
    $pixCityDefinition=$driver==='mysql'?"VARCHAR(15) NOT NULL DEFAULT 'BRASIL'":"TEXT NOT NULL DEFAULT 'BRASIL'";
    addColumnIfMissing($pdo, 'store_settings', 'pix_key', $pixKeyDefinition);
    addColumnIfMissing($pdo, 'store_settings', 'pix_receiver_name', $pixNameDefinition);
    addColumnIfMissing($pdo, 'store_settings', 'pix_merchant_city', $pixCityDefinition);
    addColumnIfMissing($pdo, 'admin_users', 'totp_secret', "TEXT NOT NULL DEFAULT ''");
    $avatarColumnDefinition=$driver==='mysql'?'MEDIUMTEXT NULL':"TEXT NOT NULL DEFAULT ''";
    addColumnIfMissing($pdo, 'admin_users', 'avatar_data', $avatarColumnDefinition);
    addColumnIfMissing($pdo, 'delivery_users', 'avatar_data', $avatarColumnDefinition);
    $usernameColumnDefinition=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'VARCHAR(40) NULL':'TEXT';
    addColumnIfMissing($pdo, 'admin_users', 'username', $usernameColumnDefinition);
    ensureAdminUsernameIndex($pdo);
    addColumnIfMissing($pdo, 'admin_users', 'totp_enabled', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'admin_users', 'approval_status', "VARCHAR(20) NOT NULL DEFAULT 'approved'");
    addColumnIfMissing($pdo, 'admin_users', 'session_version', 'INTEGER NOT NULL DEFAULT 0');
    $legacyAdminRoleAdded=addColumnIfMissing($pdo, 'admin_users', 'admin_role', "VARCHAR(20) NOT NULL DEFAULT 'staff'");
    if($legacyAdminRoleAdded){
        $legacyOwnerId=$pdo->query('SELECT id FROM admin_users ORDER BY id LIMIT 1')->fetchColumn();
        if($legacyOwnerId!==false){
            $stmt=$pdo->prepare("UPDATE admin_users SET admin_role='owner' WHERE id=?");
            $stmt->execute([(int)$legacyOwnerId]);
        }
    }
    addColumnIfMissing($pdo, 'admin_users', 'can_manage_orders', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'admin_users', 'can_manage_products', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'admin_users', 'can_manage_delivery', 'INTEGER NOT NULL DEFAULT 0');
    $staffRoleAdded=addColumnIfMissing($pdo, 'admin_users', 'staff_role', "VARCHAR(24) NOT NULL DEFAULT 'attendant'");
    if($staffRoleAdded){
        $pdo->exec("UPDATE admin_users SET staff_role=CASE
            WHEN admin_role='owner' THEN 'attendant'
            WHEN can_manage_orders=1 AND can_manage_products=1 AND can_manage_delivery=1 THEN 'administrator'
            WHEN can_manage_orders=1 AND can_manage_products=1 THEN 'manager'
            WHEN can_manage_products=1 AND can_manage_orders=0 AND can_manage_delivery=0 THEN 'inventory'
            WHEN can_manage_orders=1 AND can_manage_delivery=1 AND can_manage_products=0 THEN 'delivery_ops'
            ELSE 'custom' END");
    }
    $pdo->exec("UPDATE admin_users SET admin_role='staff',active=1,approval_status='approved' WHERE approval_status='pending'");
    if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){
        $pdo->exec('INSERT IGNORE INTO admin_setup_state(id,completed_at) VALUES(1,NULL)');
    }else{
        $pdo->exec('INSERT OR IGNORE INTO admin_setup_state(id,completed_at) VALUES(1,NULL)');
    }
    $pdo->exec("UPDATE admin_setup_state SET completed_at=CURRENT_TIMESTAMP WHERE id=1 AND completed_at IS NULL AND EXISTS (SELECT 1 FROM admin_users WHERE admin_role='owner')");
    addColumnIfMissing($pdo, 'payments', 'provider', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'payments', 'provider_payment_id', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'payments', 'provider_checkout_url', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'orders', 'canceled_at', 'TEXT');
    addColumnIfMissing($pdo, 'orders', 'cancellation_reason', 'TEXT');
    addColumnIfMissing($pdo, 'orders', 'cancelled_by', "TEXT CHECK(cancelled_by IN ('customer','store','system'))");
    addColumnIfMissing($pdo, 'orders', 'cancel_token', "TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'orders', 'printed_at', 'TEXT');
    addColumnIfMissing($pdo, 'orders', 'archived_at', 'TEXT');
    addColumnIfMissing($pdo, 'customers', 'consent_given', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'customers', 'consented_at', 'TEXT');
    addColumnIfMissing($pdo, 'customers', 'privacy_policy_version', "TEXT NOT NULL DEFAULT '1.0'");
    addColumnIfMissing($pdo, 'customers', 'data_retention_until', 'TEXT');
    addColumnIfMissing($pdo, 'customers', 'email', 'VARCHAR(254) NULL');
    addColumnIfMissing($pdo, 'customers', 'password_hash', 'VARCHAR(255) NULL');
    addColumnIfMissing($pdo, 'customers', 'session_version', 'INTEGER NOT NULL DEFAULT 0');
    addColumnIfMissing($pdo, 'store_settings', 'customer_data_retention_days', 'INTEGER NOT NULL DEFAULT 365');
    addColumnIfMissing($pdo, 'store_settings', 'opening_schedule', $driver==='mysql'?'TEXT NULL':"TEXT NOT NULL DEFAULT ''");
    addColumnIfMissing($pdo, 'store_settings', 'printer_paper_width_mm', $driver==='mysql'?'TINYINT UNSIGNED NOT NULL DEFAULT 80':'INTEGER NOT NULL DEFAULT 80');
    addColumnIfMissing($pdo, 'store_settings', 'printer_auto_print', $driver==='mysql'?'TINYINT(1) NOT NULL DEFAULT 1':'INTEGER NOT NULL DEFAULT 1');
    if ($driver==='mysql') {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');
        $stmt->execute(['customers','uq_customers_email']);
        if (!(int)$stmt->fetchColumn()) $pdo->exec('CREATE UNIQUE INDEX uq_customers_email ON customers(email)');
    } else {
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_customers_email ON customers(email)');
    }
    ensureIndex($pdo,'login_attempts','idx_login_attempts_email_ip_time','email,ip_address,created_at');
    ensureIndex($pdo,'login_attempts','idx_login_attempts_created','created_at');
    ensureIndex($pdo,'customer_login_attempts','idx_customer_login_email_ip_time','email_key,client_key,created_at');
    ensureIndex($pdo,'customer_login_attempts','idx_customer_login_created','created_at');
    ensureIndex($pdo,'orders','idx_orders_customer','customer_id');
    if ($driver==='mysql') {
        $stmt=$pdo->prepare('SELECT non_unique FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=? LIMIT 1');
        $stmt->execute(['payment_events','idx_payment_events_provider']);
        $providerIndex=$stmt->fetchColumn();
        if ($providerIndex!==false&&(int)$providerIndex===0) $pdo->exec('ALTER TABLE payment_events DROP INDEX idx_payment_events_provider');
    } else {
        foreach($pdo->query("PRAGMA index_list('payment_events')")->fetchAll() as $index){
            if($index['name']==='idx_payment_events_provider'&&(int)$index['unique']===1)$pdo->exec('DROP INDEX idx_payment_events_provider');
        }
    }
    ensureIndex($pdo,'payment_events','idx_payment_events_provider','provider_payment_id');
    ensureIndex($pdo,'api_rate_limits','idx_api_rate_limits_window','endpoint,client_key,created_at');
    ensureIndex($pdo,'order_items','idx_order_items_product_order','product_id,order_id');
    ensureIndex($pdo,'product_components','idx_product_components_component','component_product_id');
    ensureIndex($pdo,'order_stock_deductions','idx_order_stock_deductions_product','product_id,restored_at');
    ensureIndex($pdo,'stock_movements','idx_stock_movements_product_created','product_id,id');
    $defaults = ['AD LANCHES', 'Sabor que conquista', '33 99804-5336', 'Terça a domingo · 18h30 às 23h30', 1, 1, 1, 0, 0, 1, 1, 1, 1];
    $insertMode=$driver==='mysql'?'INSERT IGNORE':'INSERT OR IGNORE';
    $insertSettings = $pdo->prepare($insertMode . ' INTO store_settings (id,store_name,tagline,phone,opening_hours,is_open,delivery_enabled,pickup_enabled,delivery_fee_cents,minimum_order_cents,pix_enabled,card_enabled,cash_enabled,pay_on_delivery_enabled) VALUES (1,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $insertSettings->execute($defaults);
    $defaultScheduleJson=json_encode(defaultOpeningSchedule(),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $updateStoreDefaults=$pdo->prepare("UPDATE store_settings SET opening_schedule=? WHERE id=1 AND (opening_schedule IS NULL OR opening_schedule='')");
    $updateStoreDefaults->execute([$defaultScheduleJson]);
    $pdo->exec("UPDATE store_settings SET store_name='AD LANCHES' WHERE id=1 AND LOWER(TRIM(store_name))='a lanches'");

    $seed = [
        ['Hambúrguer simples','hamburguer','Pão, bife, salada, milho e batata.',1000],
        ['Comilão','hamburguer','Pão, bife, ovo, salada, milho e batata.',1400],
        ['X Burguer','hamburguer','Pão, bife, queijo, salada, milho e batata.',1600],
        ['Bacon Burguer','hamburguer','Pão, bife, bacon, salada, milho e batata.',1700],
        ['Egg Bacon','hamburguer','Pão, bife, ovo, bacon, salada, milho e batata.',1800],
        ['X Egg','hamburguer','Pão, bife, ovo, queijo, salada, milho e batata.',1700],
        ['X Bacon','hamburguer','Pão, bife, bacon, queijo, salada, milho e batata.',2000],
        ['X Egg Bacon','hamburguer','Pão, bife, ovo, bacon, queijo, salada, milho e batata.',2200],
        ['X Frango','hamburguer','Pão, bife, frango, queijo, salada, milho e batata.',2000],
        ['X Tudo','hamburguer','Pão, bife, ovo, bacon, presunto, queijo, salada, milho e batata.',2300],
        ['X Tonelada','hamburguer','Pão, 2bife, 2ovo, bacon, frango, 2presunto, 2queijo, salada, milho e batata.',3000],
        ['Macarrão Bacon','macarrao','Bacon, cebola, tomate, pimentão, milho e queijo.',1800],
        ['Macarrão Calabresa','macarrao','Calabresa, cebola, tomate, pimentão, milho e queijo.',1800],
        ['Macarrão Frango','macarrao','Frango, cebola, tomate, pimentão, milho e queijo.',1800],
        ['Coca-Cola 2 Litros','bebidas','',1700],
    ];
    $seedProducts = static function() use ($pdo,$seed): void {
        $count=(int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        if($count!==0)return;
        $insert=$pdo->prepare('INSERT INTO products(name,category,description,price_cents,sort_order) VALUES(?,?,?,?,?)');
        foreach($seed as $index=>$item)$insert->execute([...$item,$index]);
    };
    if($driver==='mysql'){
        $pdo->beginTransaction();
        try{
            $settingsLock=$pdo->query('SELECT id FROM store_settings WHERE id=1 FOR UPDATE')->fetchColumn();
            if($settingsLock===false)throw new RuntimeException('Não foi possível bloquear a inicialização do catálogo.');
            $seedProducts();
            $pdo->commit();
        }catch(Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }else{
        $seedProducts();
    }
    $photoMap = [
        'Hambúrguer simples'=>'/assets/products/solicitamenu/hamburguer-simples.webp','Comilão'=>'/assets/products/solicitamenu/comilao.webp',
        'X Burguer'=>'/assets/products/solicitamenu/x-burguer.webp','Bacon Burguer'=>'/assets/products/solicitamenu/bacon-burguer.webp',
        'Egg Bacon'=>'/assets/products/solicitamenu/egg-bacon.webp','X Egg'=>'/assets/products/solicitamenu/x-egg.webp',
        'X Bacon'=>'/assets/products/solicitamenu/x-bacon.webp','X Egg Bacon'=>'/assets/products/solicitamenu/x-egg-bacon.webp',
        'X Frango'=>'/assets/products/solicitamenu/x-frango.webp','X Tudo'=>'/assets/products/solicitamenu/x-tudo.webp',
        'X Tonelada'=>'/assets/products/solicitamenu/x-tonelada.webp','Macarrão Bacon'=>'/assets/products/solicitamenu/macarrao-bacon.webp',
        'Macarrão Calabresa'=>'/assets/products/solicitamenu/macarrao-calabresa.webp','Macarrão Frango'=>'/assets/products/solicitamenu/macarrao-frango.webp',
        'Coca-Cola 2 Litros'=>'/assets/products/solicitamenu/coca-cola-2l.webp',
    ];
    $sourceCatalog = [
        ['Hambúrguer','Hambúrguer simples','Pão, bife, salada, milho e batata.','hamburguer',1000,'/assets/products/hamburguer.webp'],
        ['Comilão','Comilão','Pão, bife, ovo, salada, milho e batata.','hamburguer',1400,'/assets/products/comilao.webp'],
        ['X Burguer','X Burguer','Pão, bife, queijo, salada, milho e batata.','hamburguer',1600,'/assets/products/x-burguer.webp'],
        ['Bacon Burguer','Bacon Burguer','Pão, bife, bacon, salada, milho e batata.','hamburguer',1700,'/assets/products/bacon-burguer.webp'],
        ['Egg Bacon','Egg Bacon','Pão, bife, ovo, bacon, salada, milho e batata.','hamburguer',1800,'/assets/products/egg-bacon.webp'],
        ['X Egg','X Egg','Pão, bife, ovo, queijo, salada, milho e batata.','hamburguer',1700,'/assets/products/x-egg.webp'],
        ['X Bacon','X Bacon','Pão, bife, bacon, queijo, salada, milho e batata.','hamburguer',2000,'/assets/products/x-bacon.webp'],
        ['X Egg Bacon','X Egg Bacon','Pão, bife, ovo, bacon, queijo, salada, milho e batata.','hamburguer',2200,'/assets/products/x-egg-bacon.webp'],
        ['X Frango','X Frango','Pão, bife, frango, queijo, salada, milho e batata.','hamburguer',2000,'/assets/products/x-frango.webp'],
        ['X Tudo','X Tudo','Pão, bife, ovo, bacon, presunto, queijo, salada, milho e batata.','hamburguer',2300,'/assets/products/x-tudo.webp'],
        ['X Tonelada','X Tonelada','Pão, 2bife, 2ovo, bacon, frango, 2presunto, 2queijo, salada, milho e batata.','hamburguer',3000,'/assets/products/x-tonelada.webp'],
        ['Macarrão Bacon','Macarrão Bacon','Bacon, cebola, tomate, pimentão, milho e queijo.','macarrao',1800,'/assets/products/macarrao-bacon.webp'],
        ['Macarrão Calabresa','Macarrão Calabresa','Calabresa, cebola, tomate, pimentão, milho e queijo.','macarrao',1800,'/assets/products/macarrao-calabresa.webp'],
        ['Macarrão Frango','Macarrão Frango','Frango, cebola, tomate, pimentão, milho e queijo.','macarrao',1800,'/assets/products/macarrao-frango.webp'],
    ];
    $syncCatalog=$pdo->prepare('UPDATE products SET name=?,description=?,price_cents=? WHERE name=? AND category=? AND is_combo=0');
    $syncPhoto=$pdo->prepare('UPDATE products SET image_url=? WHERE name=? AND (image_url=? OR image_url=?)');
    foreach($sourceCatalog as [$oldName,$name,$description,$category,$price,$oldPhoto]){
        $syncCatalog->execute([$name,$description,$price,$oldName,$category]);
        $newPhoto=$photoMap[$name];
        $syncPhoto->execute([$newPhoto,$name,'',$oldPhoto]);
    }
    $colaExists=$pdo->prepare('SELECT id FROM products WHERE LOWER(name)=LOWER(?) AND LOWER(category)=LOWER(?) LIMIT 1');
    $colaExists->execute(['Coca-Cola 2 Litros','bebidas']);
    if($colaExists->fetchColumn()===false){
        $pdo->prepare('INSERT INTO products(name,category,description,price_cents,image_url,sort_order) VALUES(?,?,?,?,?,?)')
            ->execute(['Coca-Cola 2 Litros','bebidas','',1700,$photoMap['Coca-Cola 2 Litros'],count($seed)]);
    }
    $assignPhoto = $pdo->prepare("UPDATE products SET image_url=? WHERE name=? AND image_url=''");
    foreach ($photoMap as $name=>$path) $assignPhoto->execute([$path,$name]);
    if($driver==='mysql'){
        $stmt=$pdo->prepare('INSERT INTO app_schema_meta(id,version) VALUES(1,?) ON DUPLICATE KEY UPDATE version=VALUES(version)');
    }else{
        $stmt=$pdo->prepare('INSERT OR REPLACE INTO app_schema_meta(id,version) VALUES(1,?)');
    }
    $stmt->execute([$currentSchemaVersion]);
    }finally{
        if($schemaLockAcquired){
            $release=$pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$schemaLockName]);
        }
        if(is_resource($schemaLockHandle)){
            flock($schemaLockHandle,LOCK_UN);
            fclose($schemaLockHandle);
        }
    }
    return $pdo;
}

function input(): array {
    $raw=file_get_contents('php://input') ?: '';
    if($raw=== '' && !empty($_POST)) return $_POST;
    $data=json_decode($raw,true);
    if(is_array($data)) return $data;
    $form=[];
    parse_str($raw,$form);
    return $form;
}

function settings(PDO $pdo): array {
    $row = $pdo->query('SELECT * FROM store_settings WHERE id=1')->fetch() ?: [];
    foreach (['is_open','printer_auto_print','delivery_enabled','pickup_enabled','pix_enabled','card_enabled','cash_enabled','pay_on_delivery_enabled','payment_sandbox'] as $key) {
        $row[$key] = (bool)($row[$key] ?? false);
    }
    $manualOpenEnabled=(bool)($row['is_open']??false);
    $row['manual_open_enabled']=$manualOpenEnabled;
    $row['orders_enabled']=$manualOpenEnabled;
    $row['opening_schedule']=parseOpeningSchedule($row['opening_schedule']??'');
    $row['opening_hours']=formatOpeningHours($row['opening_schedule']);
    $row['is_open']=$manualOpenEnabled&&storeIsOpenNow($row['opening_schedule']);
    foreach (['delivery_fee_cents','minimum_order_cents','customer_data_retention_days','printer_paper_width_mm'] as $key) $row[$key] = (int)($row[$key] ?? 0);
    $row['mercado_pago_access_token_configured']=(trim((string)getenv('MERCADO_PAGO_ACCESS_TOKEN'))!=='');
    $row['mercado_pago_public_key_configured']=(trim((string)getenv('MERCADO_PAGO_PUBLIC_KEY'))!=='');
    $row['mercado_pago_webhook_secret_configured']=(trim((string)getenv('MERCADO_PAGO_WEBHOOK_SECRET'))!=='');
    return $row;
}

function publicStoreSettings(PDO $pdo): array {
    $settings=settings($pdo);
    $publicKeys=[
        'store_name','tagline','logo_url','phone','whatsapp_phone','opening_hours',
        'is_open','orders_enabled','opening_schedule','delivery_enabled','pickup_enabled','delivery_fee_cents','minimum_order_cents',
        'pix_enabled','card_enabled','cash_enabled','pay_on_delivery_enabled','pix_key','pix_receiver_name','pix_merchant_city',
    ];
    $public=array_intersect_key($settings,array_flip($publicKeys));
    if(empty($settings['pix_enabled'])){
        unset($public['pix_key'],$public['pix_receiver_name'],$public['pix_merchant_city']);
    }
    $public['online_payment_available']=($settings['payment_provider']??'')==='mercado_pago'
        &&!empty($settings['mercado_pago_access_token_configured']);
    return $public;
}

function validImageUrl(string $url): bool {
    if ($url === '') return true;
    if (str_starts_with($url, '/assets/') || str_starts_with($url, '/manus-storage/')) return !str_contains($url, '..');
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return $scheme === 'https';
}

function updateEnvValues(array $values): void {
    $path=dirname(__DIR).'/.env';
    $lines=is_file($path)?file($path,FILE_IGNORE_NEW_LINES):[];
    $keys=array_keys($values);
    $seen=[];
    $updated=[];
    foreach($lines as $line){
        $trimmed=trim($line);
        if($trimmed=== '' || str_starts_with($trimmed,'#')){
            $updated[]=$line;
            continue;
        }
        $match=preg_match('/^export\s+([A-Za-z_][A-Za-z0-9_]*)=(.*)$/',$trimmed,$matches);
        if(!$match)$match=preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/',$trimmed,$matches);
        if($match && in_array($matches[1],$keys,true)){
            $seen[$matches[1]]=true;
            $updated[]=$matches[1].'='.str_replace(["\r","\n"],'',(string)$values[$matches[1]]);
        }else{
            $updated[]=$line;
        }
    }
    foreach($values as $key=>$value){
        if(!isset($seen[$key]))$updated[]=$key.'='.str_replace(["\r","\n"],'',(string)$value);
    }
    $tmp=$path.'.tmp';
    if(!@file_put_contents($tmp,implode(PHP_EOL,$updated).PHP_EOL,LOCK_EX))respond(['error'=>'Não foi possível gravar as credenciais no servidor.'],500);
    if(!@rename($tmp,$path)) {
        @unlink($tmp);
        respond(['error'=>'Não foi possível ativar as credenciais de pagamento.'],500);
    }
    @chmod($path,0600);
    foreach($values as $key=>$value){
        putenv($key.'='.$value);
        $_ENV[$key]=(string)$value;
    }
}

try {
    $pdo = database();
    $GLOBALS['pdo']=$pdo;
    if(!$skipRequestMaintenance){
        $pendingRequestCutoff=gmdate('Y-m-d H:i:s',time()-2592000);
        $pdo->prepare("DELETE FROM admin_users WHERE approval_status='pending' AND created_at<?")->execute([$pendingRequestCutoff]);
        $expiredAnonymizations=applyExpiredDataRetention($pdo);
        if($expiredAnonymizations>0) audit($pdo,null,'lgpd_data_retention_auto',['customers_anonymized'=>$expiredAnonymizations]);
    }
    if ($action === 'auth-me') {
        $count=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE active=1 AND approval_status='approved' AND admin_role='owner'")->fetchColumn();
        $ownerExists=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE admin_role='owner'")->fetchColumn()>0;
        $setupCompleted=$pdo->query('SELECT completed_at FROM admin_setup_state WHERE id=1')->fetchColumn();
        $setupToken=trim((string)getenv('ALANCHES_ADMIN_SETUP_TOKEN'));
        $setupAvailable=!$ownerExists&&empty($setupCompleted)&&strlen($setupToken)>=32;
        $setupLocked=$ownerExists||!empty($setupCompleted);
        respond(['authenticated'=>adminAllowed(),'user'=>$_SESSION['admin']??null,'configured'=>$count>0,'setup_required'=>$count===0,'setup_available'=>$setupAvailable,'setup_locked'=>$setupLocked,'csrf_token'=>csrfToken()]);
    }
    if ($action === 'setup-first-admin' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (publicRequestRateLimited($pdo,'setup-first-admin',5,3600)) respond(['error'=>'Muitas tentativas. Tente novamente mais tarde.'],429);
        $expectedToken=trim((string)getenv('ALANCHES_ADMIN_SETUP_TOKEN'));
        if (strlen($expectedToken)<32) respond(['error'=>'O cadastro inicial ainda não está habilitado no servidor.'],503);
        $data=input();
        $providedToken=(string)($data['setup_token']??'');
        if (strlen($providedToken)>512||!hash_equals($expectedToken,$providedToken)) respond(['error'=>'Código de configuração inválido.'],403);
        $email=strtolower(trim((string)($data['email']??'')));
        $name=trim((string)($data['name']??''));
        $username=strtolower(trim((string)($data['username']??'')));
        $password=(string)($data['password']??'');
        $confirmation=(string)($data['password_confirmation']??'');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254) respond(['error'=>'Informe um e-mail válido.'],422);
        if (mb_strlen($name)<2||mb_strlen($name)>80) respond(['error'=>'Informe um nome válido.'],422);
        if (!validUsername($username)) respond(['error'=>'Use um nome de usuário de 3 a 30 caracteres: letras, números, ponto, hífen ou sublinhado.'],422);
        if (strlen($password)<12||strlen($password)>256) respond(['error'=>'Use uma senha entre 12 e 256 caracteres.'],422);
        if (!hash_equals($password,$confirmation)) respond(['error'=>'As duas senhas não coincidem.'],422);
        $pdo->beginTransaction();
        try {
            $claimSetup=$pdo->prepare('UPDATE admin_setup_state SET completed_at=CURRENT_TIMESTAMP WHERE id=1 AND completed_at IS NULL');
            $claimSetup->execute();
            if ($claimSetup->rowCount()!==1) {
                $pdo->rollBack();
                respond(['error'=>'O cadastro do administrador principal já foi concluído.'],409);
            }
            $ownerCount=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE admin_role='owner'")->fetchColumn();
            if ($ownerCount>0) {
                $pdo->rollBack();
                respond(['error'=>'O cadastro do administrador principal já foi concluído.'],409);
            }
            $existing=$pdo->prepare('SELECT id FROM admin_users WHERE lower(email)=? OR lower(username)=?');
            $existing->execute([$email,$username]);
            if ($existing->fetch()) {
                $pdo->rollBack();
                respond(['error'=>'Já existe uma conta com esse e-mail ou nome de usuário.'],409);
            }
            $stmt=$pdo->prepare("INSERT INTO admin_users(email,username,name,password_hash,active,approval_status,admin_role) VALUES(?,?,?,?,1,'approved','owner')");
            $stmt->execute([$email,$username,$name,password_hash($password,PASSWORD_ARGON2ID)]);
            $details=json_encode(['email'=>$email,'username'=>$username,'name'=>$name],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $audit=$pdo->prepare('INSERT INTO audit_log(admin_id,action,details,ip_address,user_agent) VALUES(NULL,?,?,?,?)');
            $audit->execute(['initial_admin_created',(string)$details,clientIp(),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500)]);
            $pdo->commit();
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $driverCode=(int)($error->errorInfo[1]??0);
            $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $uniqueViolation=($driver==='mysql'&&$driverCode===1062)||($driver==='sqlite'&&in_array($driverCode,[19,1555,2067],true));
            if ($uniqueViolation) respond(['error'=>'Já existe uma conta com esse e-mail ou nome de usuário.'],409);
            throw $error;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        respond(['ok'=>true,'message'=>'Administrador principal criado. Entre na sua conta e ative o MFA.']);
    }
    if ($action === 'delivery-auth-me') {
        if ($_SERVER['REQUEST_METHOD']!=='GET') respond(['error'=>'Método não permitido.'],405);
        $user=deliveryAllowed($pdo)?$_SESSION['delivery']:null;
        respond(['authenticated'=>$user!==null,'user'=>$user,'csrf_token'=>csrfToken()]);
    }
    if ($action === 'account-invite-info') {
        if ($_SERVER['REQUEST_METHOD']!=='GET') respond(['error'=>'Método não permitido.'],405);
        if (publicRequestRateLimited($pdo,'account-invite-info',10,3600)) respond(['error'=>'Muitas tentativas. Tente novamente mais tarde.'],429);
        $token=(string)($_GET['token']??'');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) respond(['error'=>'Este convite é inválido ou expirou.'],404);
        $stmt=$pdo->prepare('SELECT account_type,email FROM account_invites WHERE token_hash=? AND used_at IS NULL AND expires_at>?');
        $stmt->execute([hash('sha256',$token),time()]);
        $invite=$stmt->fetch();
        if (!$invite) respond(['error'=>'Este convite é inválido ou expirou.'],404);
        respond(['account_type'=>(string)$invite['account_type'],'email'=>(string)$invite['email'],'csrf_token'=>csrfToken()]);
    }
    if ($action === 'register-admin-account' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (publicRequestRateLimited($pdo,'register-admin-account',5,3600)) respond(['error'=>'Muitas tentativas. Tente novamente mais tarde.'],429);
        $ownerCount=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE active=1 AND approval_status='approved' AND admin_role='owner'")->fetchColumn();
        if ($ownerCount===0) respond(['error'=>'O cadastro de funcionários ainda não está disponível.'],503);
        $data=input();
        $email=strtolower(trim((string)($data['email']??'')));
        $name=trim((string)($data['name']??''));
        $username=strtolower(trim((string)($data['username']??'')));
        $password=(string)($data['password']??'');
        $confirmation=(string)($data['password_confirmation']??'');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254) respond(['error'=>'Informe um e-mail válido.'],422);
        if (mb_strlen($name)<2||mb_strlen($name)>80) respond(['error'=>'Informe um nome válido.'],422);
        if (!validUsername($username)) respond(['error'=>'Use um nome de usuário de 3 a 30 caracteres: letras, números, ponto, hífen ou sublinhado.'],422);
        if (strlen($password)<12||strlen($password)>256) respond(['error'=>'Use uma senha entre 12 e 256 caracteres.'],422);
        if (!hash_equals($password,$confirmation)) respond(['error'=>'As duas senhas não coincidem.'],422);
        $existing=$pdo->prepare('SELECT id FROM admin_users WHERE lower(email)=? OR lower(username)=?');
        $existing->execute([$email,$username]);
        if ($existing->fetch()) respond(['error'=>'Já existe uma conta com esse e-mail ou nome de usuário.'],409);
        $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare("INSERT INTO admin_users(email,username,name,password_hash,active,approval_status,admin_role,can_manage_orders,can_manage_products,can_manage_delivery) VALUES(?,?,?,?,1,'approved','staff',0,0,0)");
            $stmt->execute([$email,$username,$name,password_hash($password,PASSWORD_ARGON2ID)]);
            $pdo->commit();
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $driverCode=(int)($error->errorInfo[1]??0);
            $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $uniqueViolation=($driver==='mysql'&&$driverCode===1062)||($driver==='sqlite'&&in_array($driverCode,[19,1555,2067],true));
            if ($uniqueViolation) respond(['error'=>'Já existe uma conta com esse e-mail ou nome de usuário.'],409);
            throw $error;
        }
        respond(['ok'=>true,'message'=>'Conta criada. O administrador precisa liberar suas funções antes de você usar os módulos do painel.']);
    }
    if ($action === 'redeem-account-invite' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (publicRequestRateLimited($pdo,'redeem-account-invite',5,3600)) respond(['error'=>'Muitas tentativas de cadastro. Tente novamente mais tarde.'],429);
        $data=input();
        $token=(string)($data['token']??'');
        $accountType=(string)($data['account_type']??'');
        $name=trim((string)($data['name']??''));
        $username=strtolower(trim((string)($data['username']??'')));
        $password=(string)($data['password']??'');
        $confirmation=(string)($data['password_confirmation']??'');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) respond(['error'=>'Este convite é inválido ou expirou.'],404);
        if (!in_array($accountType,['admin','delivery'],true)) respond(['error'=>'Tipo de conta inválido.'],422);
        if (mb_strlen($name)<2||mb_strlen($name)>80) respond(['error'=>'Informe um nome válido.'],422);
        if (!validUsername($username)) respond(['error'=>'Use um nome de usuário de 3 a 30 caracteres: letras, números, ponto, hífen ou sublinhado.'],422);
        if (strlen($password)<12||strlen($password)>256) respond(['error'=>'Use uma senha entre 12 e 256 caracteres.'],422);
        if (!hash_equals($password,$confirmation)) respond(['error'=>'As duas senhas não coincidem.'],422);
        $stmt=$pdo->prepare('SELECT id,account_type,email,invited_by FROM account_invites WHERE token_hash=? AND used_at IS NULL AND expires_at>?');
        $stmt->execute([hash('sha256',$token),time()]);
        $invite=$stmt->fetch();
        if (!$invite||(string)$invite['account_type']!==$accountType) respond(['error'=>'Este convite é inválido ou expirou.'],404);
        $email=strtolower((string)$invite['email']);
        $table=$accountType==='admin'?'admin_users':'delivery_users';
        $existing=$pdo->prepare('SELECT id FROM '.$table.' WHERE lower(email)=? OR lower(username)=?');
        $existing->execute([$email,$username]);
        if ($existing->fetch()) respond(['error'=>'Este e-mail ou nome de usuário já está em uso.'],409);
        $pdo->beginTransaction();
        $consume=$pdo->prepare('UPDATE account_invites SET used_at=CURRENT_TIMESTAMP WHERE id=? AND used_at IS NULL AND expires_at>?');
        $consume->execute([(int)$invite['id'],time()]);
        if ($consume->rowCount()!==1) {
            $pdo->rollBack();
            respond(['error'=>'Este convite já foi usado ou expirou.'],409);
        }
        try {
            if ($accountType==='admin') {
                $stmt=$pdo->prepare("INSERT INTO admin_users(email,username,name,password_hash,active,approval_status,admin_role,can_manage_orders,can_manage_products,can_manage_delivery) VALUES(?,?,?,?,1,'approved','staff',0,0,0)");
                $stmt->execute([$email,$username,$name,password_hash($password,PASSWORD_ARGON2ID)]);
                $user=['id'=>(int)$pdo->lastInsertId(),'email'=>$email,'username'=>$username,'name'=>$name,'session_version'=>0,'role'=>'staff','permissions'=>['orders'=>false,'products'=>false,'delivery'=>false]];
            } else {
                $stmt=$pdo->prepare('INSERT INTO delivery_users(email,username,name,password_hash,active) VALUES(?,?,?,?,1)');
                $stmt->execute([$email,$username,$name,password_hash($password,PASSWORD_ARGON2ID)]);
                $user=['id'=>(int)$pdo->lastInsertId(),'email'=>$email,'username'=>$username,'name'=>$name,'session_version'=>0];
            }
            $pdo->commit();
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $driverCode=(int)($error->errorInfo[1]??0);
            $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $uniqueViolation=($driver==='mysql'&&$driverCode===1062)||($driver==='sqlite'&&in_array($driverCode,[19,1555,2067],true));
            if ($uniqueViolation) respond(['error'=>'Este e-mail ou nome de usuário já está em uso.'],409);
            throw $error;
        }
        if ($accountType==='admin') {
            $_SESSION=[];
            session_regenerate_id(true);
            $now=time();
            $_SESSION['admin_issued_at']=$now;
            $_SESSION['admin_last_activity']=$now;
            $_SESSION['admin_session_version']=0;
            $_SESSION['admin']=['id'=>$user['id'],'email'=>$email,'username'=>$username,'name'=>$name,'role'=>$user['role'],'permissions'=>$user['permissions']];
            audit($pdo,(int)$invite['invited_by'],'admin_invite_redeemed',['email'=>$email,'account_id'=>$user['id']]);
            respond(['ok'=>true,'account_type'=>'admin','csrf_token'=>csrfToken()]);
        }
        startDeliverySession($user);
        respond(['ok'=>true,'account_type'=>'delivery','csrf_token'=>csrfToken()]);
    }
    if ($action === 'password-reset-request' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (publicRequestRateLimited($pdo,'password-reset-request',3,3600)) respond(['error'=>'Muitas tentativas. Tente novamente mais tarde.'],429);
        $data=input();
        $email=strtolower(trim((string)($data['email']??'')));
        $accountType=(string)($data['account_type']??'');
        if (!in_array($accountType,['admin','delivery'],true)||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254) {
            respond(['error'=>'Informe um e-mail válido para solicitar a redefinição.'],422);
        }
        try {
            $base=publicBaseUrl();
        } catch (RuntimeException $error) {
            respond(['error'=>$error->getMessage()],503);
        }
        $smtpUser=trim((string)getenv('ALANCHES_GMAIL_USERNAME'));
        $smtpPassword=preg_replace('/\s+/','',trim((string)getenv('ALANCHES_GMAIL_APP_PASSWORD')))??'';
        $mailFrom=trim((string)getenv('ALANCHES_MAIL_FROM'))?:$smtpUser;
        if ($smtpUser===''||$smtpPassword===''||!filter_var($smtpUser,FILTER_VALIDATE_EMAIL)||!filter_var($mailFrom,FILTER_VALIDATE_EMAIL)||!function_exists('curl_init')) {
            respond(['error'=>'O envio de recuperação ainda não está configurado. Configure o Gmail SMTP no Vercel.'],503);
        }
        $table=$accountType==='admin'?'admin_users':'delivery_users';
        $stmt=$pdo->prepare('SELECT id,name FROM '.$table.' WHERE lower(email)=? AND active=1'.($accountType==='admin'?" AND approval_status='approved'":''));
        $stmt->execute([$email]);
        $account=$stmt->fetch();
        if ($account) {
            try {
                $token=bin2hex(random_bytes(32));
                $pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at<? OR (used_at IS NOT NULL AND created_at<?)')
                    ->execute([time(),gmdate('Y-m-d H:i:s',time()-2592000)]);
                $pdo->prepare('UPDATE password_reset_tokens SET used_at=CURRENT_TIMESTAMP WHERE account_type=? AND account_id=? AND used_at IS NULL')
                    ->execute([$accountType,(int)$account['id']]);
                $stmt=$pdo->prepare('INSERT INTO password_reset_tokens(account_type,account_id,token_hash,expires_at) VALUES(?,?,?,?)');
                $stmt->execute([$accountType,(int)$account['id'],hash('sha256',$token),time()+3600]);
                $path=$accountType==='admin'?'/panel/company/':'/delivery/';
                sendRecoveryEmail($email,(string)$account['name'],$base.$path.'?reset='.rawurlencode($token));
            } catch (RuntimeException $error) {
                $pdo->prepare('UPDATE password_reset_tokens SET used_at=CURRENT_TIMESTAMP WHERE account_type=? AND account_id=? AND used_at IS NULL')
                    ->execute([$accountType,(int)$account['id']]);
                respond(['error'=>$error->getMessage()],503);
            }
        }
        respond(['ok'=>true,'message'=>'Se houver uma conta com esse e-mail, enviaremos um link de redefinição válido por 60 minutos.']);
    }
    if ($action === 'password-reset-complete' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        $data=input();
        $token=(string)($data['token']??'');
        $accountType=(string)($data['account_type']??'');
        $password=(string)($data['password']??'');
        $confirmation=(string)($data['password_confirmation']??'');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)||!in_array($accountType,['admin','delivery'],true)) respond(['error'=>'O link de redefinição é inválido ou expirou.'],422);
        if (strlen($password)<12||strlen($password)>256) respond(['error'=>'Use uma senha entre 12 e 256 caracteres.'],422);
        if (!hash_equals($password,$confirmation)) respond(['error'=>'As duas senhas não coincidem.'],422);
        $stmt=$pdo->prepare('SELECT id,account_id FROM password_reset_tokens WHERE account_type=? AND token_hash=? AND used_at IS NULL AND expires_at>?');
        $stmt->execute([$accountType,hash('sha256',$token),time()]);
        $reset=$stmt->fetch();
        if (!$reset) respond(['error'=>'O link de redefinição é inválido ou expirou.'],422);
        $table=$accountType==='admin'?'admin_users':'delivery_users';
        $pdo->beginTransaction();
        $consume=$pdo->prepare('UPDATE password_reset_tokens SET used_at=CURRENT_TIMESTAMP WHERE id=? AND used_at IS NULL AND expires_at>?');
        $consume->execute([(int)$reset['id'],time()]);
        if ($consume->rowCount()!==1) {
            $pdo->rollBack();
            respond(['error'=>'O link de redefinição já foi usado ou expirou.'],409);
        }
        $stmt=$pdo->prepare('UPDATE '.$table.' SET password_hash=?,session_version=session_version+1,updated_at=CURRENT_TIMESTAMP WHERE id=? AND active=1'.($accountType==='admin'?" AND approval_status='approved'":''));
        $stmt->execute([password_hash($password,PASSWORD_ARGON2ID),(int)$reset['account_id']]);
        if ($stmt->rowCount()!==1) {
            $pdo->rollBack();
            respond(['error'=>'A conta não está ativa ou o link expirou.'],409);
        }
        $pdo->prepare('UPDATE password_reset_tokens SET used_at=CURRENT_TIMESTAMP WHERE account_type=? AND account_id=? AND used_at IS NULL')
            ->execute([$accountType,(int)$reset['account_id']]);
        $pdo->commit();
        if ($accountType==='admin') audit($pdo,(int)$reset['account_id'],'password_reset_by_email');
        respond(['ok'=>true,'message'=>'Senha redefinida. Entre com sua nova senha.']);
    }
    if ($action === 'customer-auth-me') {
        if ($_SERVER['REQUEST_METHOD']!=='GET') respond(['error'=>'Método não permitido.'],405);
        $customer=customerCurrentUser($pdo);
        $user=$customer?['email'=>$customer['email'],'name'=>$customer['name'],'phone'=>$customer['phone']]:null;
        respond(['authenticated'=>$customer!==null,'user'=>$user,'csrf_token'=>csrfToken()]);
    }
    if ($action === 'customer-register' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (publicRequestRateLimited($pdo,'customer-register',5,3600)) respond(['error'=>'Muitas tentativas de cadastro. Tente novamente mais tarde.'],429);
        $data=input();
        $name=trim((string)($data['name']??''));
        $email=strtolower(trim((string)($data['email']??'')));
        $phone=trim((string)($data['phone']??''));
        $password=(string)($data['password']??'');
        $confirmation=(string)($data['password_confirmation']??'');
        $phoneDigits=preg_replace('/\D/','',$phone);
        if(mb_strlen($name)<2||mb_strlen($name)>80)respond(['error'=>'Informe seu nome completo.'],422);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254)respond(['error'=>'Informe um e-mail válido.'],422);
        if(mb_strlen($phone)>20||strlen((string)$phoneDigits)<8||strlen((string)$phoneDigits)>15)respond(['error'=>'Informe um telefone válido com DDD.'],422);
        if(mb_strlen($password)<12||mb_strlen($password)>256||strlen($password)>256)respond(['error'=>'Use uma senha entre 12 e 256 caracteres.'],422);
        if(!hash_equals($password,$confirmation))respond(['error'=>'As duas senhas não coincidem.'],422);
        if(empty($data['data_consent']))respond(['error'=>'É necessário autorizar o uso dos dados para criar sua conta.'],422);
        $passwordHash=password_hash($password,PASSWORD_ARGON2ID);
        $stmt=$pdo->prepare('SELECT id FROM customers WHERE email=?');
        $stmt->execute([$email]);
        if(!$stmt->fetch()){
            $config=settings($pdo);
            $retentionDays=max(30,min(3650,(int)($config['customer_data_retention_days']??365)));
            $retentionUntil=date('Y-m-d H:i:s',strtotime('+'.$retentionDays.' days'));
            $stmt=$pdo->prepare('INSERT INTO customers(name,phone,consent_given,consented_at,privacy_policy_version,data_retention_until,email,password_hash) VALUES(?,?,?,?,?,?,?,?)');
            try{
                $stmt->execute([$name,$phone,1,date('Y-m-d H:i:s'),'1.1',$retentionUntil,$email,$passwordHash]);
            }catch(PDOException $error){
                $driverCode=(int)($error->errorInfo[1]??0);
                $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $uniqueViolation=($driver==='mysql'&&$driverCode===1062)||($driver==='sqlite'&&in_array($driverCode,[19,1555,2067],true));
                if($uniqueViolation)respond(['ok'=>true,'message'=>'Se este e-mail ainda não tinha conta, o cadastro foi concluído. Se já tinha, entre com a senha cadastrada.']);
                throw $error;
            }
        }
        respond(['ok'=>true,'message'=>'Se este e-mail ainda não tinha conta, o cadastro foi concluído. Se já tinha, entre com a senha cadastrada.']);
    }
    if ($action === 'customer-login' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        $data=input();
        $email=strtolower(trim((string)($data['email']??'')));
        $password=(string)($data['password']??'');
        cleanupCustomerLoginAttempts($pdo);
        if(customerLoginAttemptBlocked($pdo,$email))respond(['error'=>'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.'],429);
        if(strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)){
            recordCustomerLoginAttempt($pdo,$email,false);
            respond(['error'=>'E-mail ou senha inválidos.'],401);
        }
        $stmt=$pdo->prepare("SELECT id,email,name,phone,password_hash,session_version FROM customers WHERE email=? AND email IS NOT NULL");
        $stmt->execute([$email]);
        $customer=$stmt->fetch();
        if(!$customer&&strlen($password)<=256)password_hash($password,PASSWORD_ARGON2ID);
        $passwordMatches=$customer&&strlen($password)<=256&&password_verify($password,(string)$customer['password_hash']);
        if(!$passwordMatches){
            recordCustomerLoginAttempt($pdo,$email,false);
            respond(['error'=>'E-mail ou senha inválidos.'],401);
        }
        recordCustomerLoginAttempt($pdo,$email,true);
        startCustomerSession($customer);
        respond(['ok'=>true,'authenticated'=>true,'user'=>['email'=>(string)$customer['email'],'name'=>(string)$customer['name'],'phone'=>(string)$customer['phone']],'csrf_token'=>csrfToken()]);
    }
    if ($action === 'customer-update-profile' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        $customer=requireCustomer($pdo);
        $data=input();
        $name=trim((string)($data['name']??''));
        $phone=trim((string)($data['phone']??''));
        $phoneDigits=preg_replace('/\D/','',$phone);
        if(mb_strlen($name)<2||mb_strlen($name)>80)respond(['error'=>'Informe seu nome completo.'],422);
        if(mb_strlen($phone)>20||strlen((string)$phoneDigits)<8||strlen((string)$phoneDigits)>15)respond(['error'=>'Informe um telefone válido com DDD.'],422);
        $config=settings($pdo);
        $retentionDays=max(30,min(3650,(int)($config['customer_data_retention_days']??365)));
        $retentionUntil=date('Y-m-d H:i:s',strtotime('+'.$retentionDays.' days'));
        $stmt=$pdo->prepare('UPDATE customers SET name=?,phone=?,data_retention_until=? WHERE id=?');
        $stmt->execute([$name,$phone,$retentionUntil,$customer['id']]);
        respond(['ok'=>true,'user'=>['email'=>$customer['email'],'name'=>$name,'phone'=>$phone]]);
    }
    if ($action === 'customer-orders') {
        if ($_SERVER['REQUEST_METHOD']!=='GET') respond(['error'=>'Método não permitido.'],405);
        $customer=requireCustomer($pdo);
        $stmt=$pdo->prepare('SELECT o.code,o.fulfillment,o.total_cents,o.status,o.created_at,o.canceled_at,p.method,p.status AS payment_status FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.customer_id=? ORDER BY o.id DESC LIMIT 50');
        $stmt->execute([$customer['id']]);
        $orders=$stmt->fetchAll();
        foreach($orders as &$order){
            $items=$pdo->prepare('SELECT product_name,quantity,unit_price_cents FROM order_items WHERE order_id=(SELECT id FROM orders WHERE code=? AND customer_id=?)');
            $items->execute([$order['code'],$customer['id']]);
            $order['items']=$items->fetchAll();
        }
        unset($order);
        respond(['orders'=>$orders]);
    }
    if ($action === 'customer-logout' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        clearCustomerSession();
        unset($_SESSION['csrf_token']);
        session_regenerate_id(true);
        respond(['ok'=>true,'csrf_token'=>csrfToken()]);
    }
    if ($action === 'delivery-login' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        $data=input();
        $identifier=trim((string)($data['identifier']??''));
        $password=(string)($data['password']??'');
        if (strlen($identifier)>254) respond(['error'=>'Informe um e-mail ou nome de usuário válido.'],422);
        cleanupLoginAttempts($pdo);
        if (loginAttemptBlocked($pdo,$identifier)) respond(['error'=>'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.'],429);
        $user=deliveryLogin($pdo,$identifier,$password);
        if (!$user) {
            $pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,0)')
                ->execute([strtolower($identifier),clientIp()]);
            respond(['error'=>'Usuário ou senha inválidos.'],401);
        }
        $pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,1)')
            ->execute([strtolower($identifier),clientIp()]);
        startDeliverySession($user);
        respond(['ok'=>true,'authenticated'=>true,'user'=>$_SESSION['delivery'],'csrf_token'=>csrfToken()]);
    }
    if ($action === 'delivery-logout' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        clearDeliverySession();
        unset($_SESSION['csrf_token']);
        session_regenerate_id(true);
        respond(['ok'=>true,'csrf_token'=>csrfToken()]);
    }
    if ($action === 'delivery-orders') {
        if ($_SERVER['REQUEST_METHOD']!=='GET') respond(['error'=>'Método não permitido.'],405);
        $driver=requireDelivery($pdo);
        $stmt=$pdo->prepare("SELECT o.id,o.code,o.status,o.address,o.notes,o.created_at,c.name AS customer_name,c.phone
            FROM order_deliveries d JOIN orders o ON o.id=d.order_id JOIN customers c ON c.id=o.customer_id
            WHERE d.delivery_user_id=? AND o.fulfillment='delivery' AND o.status NOT IN ('Entregue','Cancelado')
            ORDER BY o.id DESC");
        $stmt->execute([(int)$driver['id']]);
        $orders=$stmt->fetchAll();
        foreach ($orders as &$order) {
            $items=$pdo->prepare('SELECT product_name,quantity FROM order_items WHERE order_id=? ORDER BY id');
            $items->execute([(int)$order['id']]);
            $order['items']=$items->fetchAll();
        }
        unset($order);
        respond(['orders'=>$orders]);
    }
    if ($action === 'delivery-update-order-status' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        $driver=requireDelivery($pdo);
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $status=(string)($data['status']??'');
        if (!in_array($status,['Saiu para entrega','Entregue'],true)) respond(['error'=>'Status inválido.'],422);
        $stmt=$pdo->prepare("SELECT o.id,o.status FROM order_deliveries d JOIN orders o ON o.id=d.order_id
            WHERE d.delivery_user_id=? AND o.code=? AND o.fulfillment='delivery'");
        $stmt->execute([(int)$driver['id'],$code]);
        $order=$stmt->fetch();
        if (!$order) respond(['error'=>'Este pedido não está atribuído à sua conta.'],404);
        $current=(string)$order['status'];
        $allowed=($status==='Saiu para entrega'&&$current==='Preparando')||($status==='Entregue'&&$current==='Saiu para entrega');
        if (!$allowed) respond(['error'=>'O pedido precisa estar em preparo para sair ou em rota para ser entregue.'],409);
        $stmt=$pdo->prepare('UPDATE orders SET status=? WHERE id=? AND status=?');
        $stmt->execute([$status,(int)$order['id'],$current]);
        if ($stmt->rowCount()!==1) respond(['error'=>'O pedido foi alterado por outra pessoa. Atualize a lista e tente novamente.'],409);
        audit($pdo,null,'delivery_status_updated',['code'=>$code,'driver_id'=>(int)$driver['id'],'from'=>$current,'to'=>$status]);
        respond(['ok'=>true]);
    }
    if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf();
        $data=input();
        $now=time();
        $identifier=trim((string)($data['identifier']??$data['email']??''));
        $password=(string)($data['password']??'');
        if (strlen($identifier)>254) respond(['error'=>'Informe um e-mail ou nome de usuário válido.'],422);
        cleanupLoginAttempts($pdo);
        if(loginAttemptBlocked($pdo,$identifier))respond(['error'=>'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.'],429);
        $user=adminLogin($pdo,$identifier,$password);
        if (!$user) {
            $attempt=$pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,0)');
            $attempt->execute([strtolower(trim($identifier)),clientIp()]);
            respond(['error'=>'Usuário ou senha inválidos.'],401);
        }
        clearCustomerSession();
        clearDeliverySession();
        unset($_SESSION['admin_login_attempts'],$_SESSION['admin_login_locked_until']);
        $attempt=$pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,1)');
        $attempt->execute([strtolower(trim($identifier)),clientIp()]);
        if (!empty($user['totp_enabled']) && (string)$user['totp_secret'] !== '') {
            $_SESSION['pending_admin']=$user;
            respond(['mfa_required'=>true]);
        }
        session_regenerate_id(true);
        $_SESSION['admin_issued_at']=$now;
        $_SESSION['admin_last_activity']=$now;
        $_SESSION['admin_session_version']=$user['session_version'];
        unset($user['totp_secret'],$user['session_version'],$user['totp_enabled']);
        $_SESSION['admin']=$user;
        audit($pdo,(int)$user['id'],'login',['method'=>'password']);
        respond(['ok'=>true,'user'=>$user]);
    }
    if ($action === 'mfa-login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf();
        $pending=$_SESSION['pending_admin']??null;
        if (!is_array($pending)) respond(['error'=>'A autenticação expirou. Entre novamente.'],401);
        $pendingEmail=(string)$pending['email'];
        cleanupLoginAttempts($pdo);
        if(loginAttemptBlocked($pdo,$pendingEmail))respond(['error'=>'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.'],429);
        $code=(string)(input()['code']??'');
        if (!totpVerify((string)$pending['totp_secret'],$code)) {
            $attempt=$pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,0)');
            $attempt->execute([strtolower($pendingEmail),clientIp()]);
            respond(['error'=>'Código MFA inválido.'],401);
        }
        $attempt=$pdo->prepare('INSERT INTO login_attempts(email,ip_address,successful) VALUES(?,?,1)');
        $attempt->execute([strtolower($pendingEmail),clientIp()]);
        unset($_SESSION['pending_admin']);
        session_regenerate_id(true);
        $_SESSION['admin_issued_at']=time();
        $_SESSION['admin_last_activity']=time();
        $_SESSION['admin_session_version']=$pending['session_version'];
        unset($pending['totp_secret'],$pending['session_version'],$pending['totp_enabled']);
        $_SESSION['admin']=$pending;
        audit($pdo,(int)$pending['id'],'login',['method'=>'password_mfa']);
        respond(['ok'=>true,'user'=>$pending]);
    }
    if ($action === 'logout' && $_SERVER['REQUEST_METHOD']==='POST') {
        requireCsrf();
        if (adminAllowed()) audit($pdo,(int)$_SESSION['admin']['id'],'logout');
        $_SESSION=[];
        session_destroy();
        setcookie('webdev_app_session','',['expires'=>time()-3600,'path'=>'/','secure'=>$secureCookie,'httponly'=>true,'samesite'=>$secureCookie?'None':'Lax']);
        respond(['ok'=>true]);
    }
    $moduleActions=[
        'orders'=>['orders','update-status','update-payment','mark-printed','delete-order','restore-order','whatsapp-events','mark-whatsapp-printed','delete-whatsapp-event'],
        'products'=>['admin-products','stock-movements','save-product','delete-product','whatsapp-sale'],
        'delivery'=>['admin-deliveries','assign-delivery'],
    ];
    $adminActions=[
        'admin-products','stock-movements','admin-settings','orders','save-product','delete-product','whatsapp-sale','save-settings','upload-logo',
        'update-status','update-payment','mark-printed','delete-order','restore-order','whatsapp-events','mark-whatsapp-printed',
        'delete-whatsapp-event','admin-users','delete-admin-user','admin-audit','mfa-status','mfa-setup','mfa-enable','mfa-disable',
        'change-password','apply-data-retention','create-account-invite','delivery-users','admin-deliveries','assign-delivery',
    ];
    if (in_array($action,$adminActions,true)) {
        requireAdmin();
        $permission=null;
        foreach($moduleActions as $module=>$actions){
            if(in_array($action,$actions,true)){$permission=$module;break;}
        }
        if($permission!==null) requireAdminPermission($permission);
        elseif(!in_array($action,['mfa-status','mfa-setup','mfa-enable','mfa-disable','change-password'],true)) requireAdminOwner();
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') requireCsrf();
    }

    if ($action === 'products') {
        $items = $pdo->query("SELECT p.id,p.name,p.category,p.description,p.price_cents,p.image_url,p.sort_order,p.is_combo,p.stock_quantity,
            (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.status<>'Cancelado') AS sales_count
            FROM products p WHERE p.active=1 ORDER BY p.sort_order,p.id")->fetchAll();
        $items=productMenuAvailability($items,productComponentRows($pdo));
        respond(['products'=>$items,'settings'=>publicStoreSettings($pdo)]);
    }
    if ($action === 'admin-products') {
        $items = $pdo->query('SELECT id,name,category,description,price_cents,image_url,sort_order,active,is_combo,stock_quantity,stock_alert_threshold FROM products ORDER BY sort_order,id')->fetchAll();
        $components=[];
        foreach(productComponentRows($pdo) as $component)$components[(int)$component['combo_product_id']][]=[
            'product_id'=>(int)$component['component_product_id'],
            'name'=>(string)$component['name'],
            'quantity'=>(int)$component['quantity'],
            'stock_quantity'=>$component['stock_quantity']===null?null:(int)$component['stock_quantity'],
        ];
        foreach($items as &$item){
            $item['components']=$components[(int)$item['id']]??[];
        }
        unset($item);
        respond(['products'=>$items]);
    }
    if ($action === 'stock-movements') {
        $items=$pdo->query('SELECT id,product_id,product_name,movement_type,quantity_delta,quantity_before,quantity_after,reason,order_code,actor_name,created_at FROM stock_movements ORDER BY id DESC LIMIT 100')->fetchAll();
        respond(['movements'=>$items]);
    }
    if ($action === 'whatsapp-sale' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $productId=filter_var($data['product_id']??null,FILTER_VALIDATE_INT);
        $quantity=filter_var($data['quantity']??null,FILTER_VALIDATE_INT);
        if($productId===false||$productId<1||$quantity===false||$quantity<1||$quantity>1000){
            respond(['error'=>'Informe um produto e uma quantidade entre 1 e 1.000.'],422);
        }
        $pdo->beginTransaction();
        try{
            $lockSuffix=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $stmt=$pdo->prepare('SELECT id,name,is_combo,stock_quantity FROM products WHERE id=?'.$lockSuffix);
            $stmt->execute([(int)$productId]);
            $product=$stmt->fetch();
            if(!$product){
                $pdo->rollBack();
                respond(['error'=>'Produto não encontrado.'],404);
            }
            $stockDemand=[];
            if((int)$product['is_combo']===1){
                $stmt=$pdo->prepare('SELECT pc.component_product_id,pc.quantity,p.name,p.stock_quantity
                    FROM product_components pc JOIN products p ON p.id=pc.component_product_id
                    WHERE pc.combo_product_id=? ORDER BY p.id'.$lockSuffix);
                $stmt->execute([(int)$productId]);
                $components=$stmt->fetchAll();
                if(!$components){
                    $pdo->rollBack();
                    respond(['error'=>'Este combo não possui produtos componentes configurados.'],409);
                }
                foreach($components as $component){
                    if($component['stock_quantity']===null){
                        $pdo->rollBack();
                        respond(['error'=>'Ative o controle de estoque dos componentes antes de registrar a venda do combo.'],409);
                    }
                    $stockDemand[(int)$component['component_product_id']]=(int)$component['quantity']*(int)$quantity;
                }
            }else{
                if($product['stock_quantity']===null){
                    $pdo->rollBack();
                    respond(['error'=>'Este produto ainda não tem estoque controlado. Informe primeiro a quantidade física no cadastro.'],409);
                }
                $stockDemand[(int)$productId]=(int)$quantity;
            }
            if(!reserveProductStock($pdo,$stockDemand)){
                $pdo->rollBack();
                respond(['error'=>'Estoque insuficiente para registrar essa venda. Atualize as quantidades e tente novamente.'],409);
            }
            $reason='Venda via WhatsApp: '.(int)$quantity.'x '.(string)$product['name'];
            foreach($stockDemand as $componentId=>$units){
                $stmt=$pdo->prepare('SELECT stock_quantity FROM products WHERE id=?');
                $stmt->execute([(int)$componentId]);
                $afterValue=$stmt->fetchColumn();
                if($afterValue===false||$afterValue===null)throw new RuntimeException('Não foi possível confirmar o saldo atualizado.');
                $after=(int)$afterValue;
                recordStockMovement($pdo,(int)$componentId,'manual',$after+(int)$units,$after,$reason,null,(string)($_SESSION['admin']['name']??'Administrador'));
            }
            audit($pdo,(int)$_SESSION['admin']['id'],'whatsapp_sale_recorded',[
                'product_id'=>(int)$productId,
                'product_name'=>(string)$product['name'],
                'quantity'=>(int)$quantity,
                'stock_demand'=>$stockDemand,
            ]);
            $pdo->commit();
        }catch(Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
        respond(['ok'=>true,'product_id'=>(int)$productId,'quantity'=>(int)$quantity]);
    }
    if ($action === 'admin-settings') respond(['settings'=>settings($pdo)]);
    if ($action === 'create-account-invite' && $_SERVER['REQUEST_METHOD']==='POST') {
        $data=input();
        $accountType=(string)($data['account_type']??'');
        $email=strtolower(trim((string)($data['email']??'')));
        if (!in_array($accountType,['admin','delivery'],true)) respond(['error'=>'Escolha uma função válida para o convite.'],422);
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254) respond(['error'=>'Informe um e-mail válido para o convite.'],422);
        $table=$accountType==='admin'?'admin_users':'delivery_users';
        $stmt=$pdo->prepare('SELECT id FROM '.$table.' WHERE lower(email)=?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) respond(['error'=>'Já existe uma conta com esse e-mail para essa função.'],409);
        $base=publicBaseUrl();
        $token=bin2hex(random_bytes(32));
        $pdo->prepare('DELETE FROM account_invites WHERE expires_at<? OR (used_at IS NOT NULL AND created_at<?)')
            ->execute([time(),gmdate('Y-m-d H:i:s',time()-2592000)]);
        $pdo->prepare('UPDATE account_invites SET used_at=CURRENT_TIMESTAMP WHERE account_type=? AND lower(email)=? AND used_at IS NULL')
            ->execute([$accountType,$email]);
        $stmt=$pdo->prepare('INSERT INTO account_invites(token_hash,account_type,email,invited_by,expires_at) VALUES(?,?,?,?,?)');
        $stmt->execute([hash('sha256',$token),$accountType,$email,(int)$_SESSION['admin']['id'],time()+86400]);
        audit($pdo,(int)$_SESSION['admin']['id'],'account_invite_created',['email'=>$email,'account_type'=>$accountType]);
        $path=$accountType==='admin'?'/panel/company/':'/delivery/';
        respond(['ok'=>true,'invite_url'=>$base.$path.'?invite='.rawurlencode($token),'expires_at'=>time()+86400]);
    }
    if ($action === 'admin-users') {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $rows=$pdo->query('SELECT id,email,username,name,avatar_data,active,approval_status,admin_role,staff_role,can_manage_orders,can_manage_products,can_manage_delivery,totp_enabled,created_at,updated_at FROM admin_users ORDER BY name,email')->fetchAll();
            foreach($rows as &$row){$row['role']=$row['admin_role']==='owner'?'owner':$row['staff_role'];unset($row['admin_role'],$row['staff_role']);}
            unset($row);
            respond(['users'=>$rows]);
        }
        $data=input();
        $email=strtolower(trim((string)($data['email']??'')));
        $username=strtolower(trim((string)($data['username']??'')));
        $name=trim((string)($data['name']??'Administrador'));
        $password=(string)($data['password']??'');
        $id=filter_var($data['id']??null,FILTER_VALIDATE_INT);
        $active=!empty($data['active'])?1:0;
        $staffRole=(string)($data['role']??'custom');
        if($staffRole==='owner')$staffRole='custom';
        $rolePermissions=[
            'administrator'=>['orders','products','delivery'],
            'manager'=>['orders','products'],
            'attendant'=>['orders'],
            'inventory'=>['products'],
            'delivery_ops'=>['orders','delivery'],
            'custom'=>null,
        ];
        if(!array_key_exists($staffRole,$rolePermissions))respond(['error'=>'Escolha uma função válida para a conta.'],422);
        $permissions=$data['permissions']??[];
        if(!is_array($permissions)) respond(['error'=>'Selecione permissões válidas para a conta.'],422);
        if($rolePermissions[$staffRole]!==null)$permissions=$rolePermissions[$staffRole];
        foreach($permissions as $permission){
            if(!in_array($permission,['orders','products','delivery'],true)) respond(['error'=>'Uma das permissões selecionadas é inválida.'],422);
        }
        $canManageOrders=in_array('orders',$permissions,true)?1:0;
        $canManageProducts=in_array('products',$permissions,true)?1:0;
        $canManageDelivery=in_array('delivery',$permissions,true)?1:0;
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($name)<2||mb_strlen($name)>80) respond(['error'=>'Informe um e-mail e nome válidos.'],422);
        if (($username!==''&&!validUsername($username))||(!$id&&!validUsername($username))) respond(['error'=>'Informe um nome de usuário válido, com 3 a 30 caracteres.'],422);
        if (!$id && strlen($password)<12) respond(['error'=>'Use uma senha com pelo menos 12 caracteres.'],422);
        if ($username!=='') {
            $duplicate=$pdo->prepare('SELECT id FROM admin_users WHERE lower(username)=? AND (? IS NULL OR id<>?)');
            $duplicate->execute([$username,$id,$id]);
            if ($duplicate->fetch()) respond(['error'=>'Esse nome de usuário já está em uso.'],409);
        }
        if ($id) {
            if((int)$id===(int)$_SESSION['admin']['id']&&!$active)respond(['error'=>'Você não pode desativar a própria conta durante o uso.'],409);
            $target=$pdo->prepare('SELECT active,approval_status,admin_role,staff_role,can_manage_orders,can_manage_products,can_manage_delivery,avatar_data FROM admin_users WHERE id=?');$target->execute([(int)$id]);$targetRow=$target->fetch();
            if(!$targetRow)respond(['error'=>'Conta administrativa não encontrada.'],404);
            $avatarData=array_key_exists('avatar_data',$data)?normalizeAvatarData($data['avatar_data']):(string)($targetRow['avatar_data']??'');
            if((string)$targetRow['admin_role']==='owner'&&(bool)$targetRow['active']&&!$active){
                $activeOwnerCount=(int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE active=1 AND approval_status='approved' AND admin_role='owner'")->fetchColumn();
                if($activeOwnerCount<=1)respond(['error'=>'É necessário manter pelo menos um administrador principal ativo.'],409);
            }
            if($password!==''&&strlen($password)<12)respond(['error'=>'Use uma senha com pelo menos 12 caracteres.'],422);
            $approvalStatus=$active?'approved':(string)$targetRow['approval_status'];
            $isStaff=(string)$targetRow['admin_role']!=='owner';
            $canManageOrders=$isStaff?$canManageOrders:(int)$targetRow['can_manage_orders'];
            $canManageProducts=$isStaff?$canManageProducts:(int)$targetRow['can_manage_products'];
            $canManageDelivery=$isStaff?$canManageDelivery:(int)$targetRow['can_manage_delivery'];
            $staffRole=$isStaff?$staffRole:(string)$targetRow['staff_role'];
            $permissionsChanged=$isStaff&&(
                $canManageOrders!==(int)$targetRow['can_manage_orders']
                ||$canManageProducts!==(int)$targetRow['can_manage_products']
                ||$canManageDelivery!==(int)$targetRow['can_manage_delivery']
                ||$staffRole!==(string)$targetRow['staff_role']
            );
            if($password!==''){
                $stmt=$pdo->prepare('UPDATE admin_users SET email=?,username=?,name=?,avatar_data=?,active=?,approval_status=?,staff_role=?,can_manage_orders=?,can_manage_products=?,can_manage_delivery=?,password_hash=?,totp_secret=?,totp_enabled=0,session_version=session_version+1,updated_at=CURRENT_TIMESTAMP WHERE id=?');
                $stmt->execute([$email,$username!==''?$username:null,$name,$avatarData,$active,$approvalStatus,$staffRole,$canManageOrders,$canManageProducts,$canManageDelivery,password_hash($password,PASSWORD_ARGON2ID),'',(int)$id]);
                audit($pdo,(int)$_SESSION['admin']['id'],'admin_password_reset',['email'=>$email,'target_id'=>(int)$id]);
            }else{
                $sessionVersionReset=(!$active||$permissionsChanged)?'session_version=session_version+1,':'';
                $stmt=$pdo->prepare('UPDATE admin_users SET email=?,username=?,name=?,avatar_data=?,active=?,approval_status=?,staff_role=?,can_manage_orders=?,can_manage_products=?,can_manage_delivery=?,'.$sessionVersionReset.'updated_at=CURRENT_TIMESTAMP WHERE id=?');
                $stmt->execute([$email,$username!==''?$username:null,$name,$avatarData,$active,$approvalStatus,$staffRole,$canManageOrders,$canManageProducts,$canManageDelivery,(int)$id]);
            }
            audit($pdo,(int)$_SESSION['admin']['id'],'admin_user_updated',['email'=>$email,'active'=>$active,'role'=>$staffRole,'permissions'=>['orders'=>$canManageOrders,'products'=>$canManageProducts,'delivery'=>$canManageDelivery],'target_id'=>(int)$id]);
        } else {
            $avatarData=normalizeAvatarData($data['avatar_data']??'');
            $stmt=$pdo->prepare("INSERT INTO admin_users(email,username,name,avatar_data,password_hash,active,approval_status,admin_role,staff_role,can_manage_orders,can_manage_products,can_manage_delivery) VALUES(?,?,?,?,?,?,'approved','staff',?,?,?,?)");
            $stmt->execute([$email,$username,$name,$avatarData,password_hash($password,PASSWORD_ARGON2ID),$active,$staffRole,$canManageOrders,$canManageProducts,$canManageDelivery]);
            audit($pdo,(int)$_SESSION['admin']['id'],'admin_user_created',['email'=>$email,'active'=>$active,'role'=>$staffRole,'permissions'=>['orders'=>$canManageOrders,'products'=>$canManageProducts,'delivery'=>$canManageDelivery]]);
        }
        respond(['ok'=>true]);
    }
    if ($action === 'delete-admin-user' && $_SERVER['REQUEST_METHOD']==='POST') {
        $id=filter_var(input()['id']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<1)respond(['error'=>'Conta administrativa inválida.'],422);
        if((int)$id===(int)$_SESSION['admin']['id'])respond(['error'=>'Você não pode excluir a própria conta.'],409);
        $stmt=$pdo->prepare('SELECT id,email,name,admin_role FROM admin_users WHERE id=?');
        $stmt->execute([(int)$id]);
        $target=$stmt->fetch();
        if(!$target)respond(['error'=>'Conta administrativa não encontrada.'],404);
        if((string)$target['admin_role']==='owner')respond(['error'=>'O administrador principal não pode ser excluído; desative somente outra conta principal, mantendo ao menos uma ativa.'],409);
        $references=$pdo->prepare('SELECT (SELECT COUNT(*) FROM order_deliveries WHERE assigned_by=?)+(SELECT COUNT(*) FROM account_invites WHERE invited_by=?)');
        $references->execute([(int)$id,(int)$id]);
        if((int)$references->fetchColumn()>0)respond(['error'=>'Esta conta está ligada a entregas ou convites antigos. Desative-a para bloquear o acesso e preservar o histórico.'],409);
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM password_reset_tokens WHERE account_type='admin' AND account_id=?")->execute([(int)$id]);
        $pdo->prepare('DELETE FROM login_attempts WHERE lower(email)=?')->execute([strtolower((string)$target['email'])]);
        $pdo->prepare('DELETE FROM admin_users WHERE id=?')->execute([(int)$id]);
        audit($pdo,(int)$_SESSION['admin']['id'],'admin_user_deleted',['target_id'=>(int)$id,'email'=>(string)$target['email'],'name'=>(string)$target['name']]);
        $pdo->commit();
        respond(['ok'=>true]);
    }
    if ($action === 'delivery-users') {
        if ($_SERVER['REQUEST_METHOD']==='GET') {
            $rows=$pdo->query('SELECT id,email,username,name,avatar_data,active,created_at,updated_at FROM delivery_users ORDER BY active DESC,name,email')->fetchAll();
            respond(['users'=>$rows]);
        }
        $data=input();
        $id=filter_var($data['id']??null,FILTER_VALIDATE_INT);
        $operation=(string)($data['operation']??'save');
        if(!$id||$id<1)respond(['error'=>'Conta de entregador inválida.'],422);
        $lookup=$pdo->prepare('SELECT id,email,username,name,avatar_data FROM delivery_users WHERE id=?');
        $lookup->execute([(int)$id]);
        $existing=$lookup->fetch();
        if(!$existing)respond(['error'=>'Conta de entregador não encontrada.'],404);
        if($operation==='delete'){
            $assignments=$pdo->prepare('SELECT COUNT(*) FROM order_deliveries WHERE delivery_user_id=?');
            $assignments->execute([(int)$id]);
            if((int)$assignments->fetchColumn()>0)respond(['error'=>'Este entregador aparece no histórico de entregas. Desative a conta para bloquear o acesso e preservar o histórico.'],409);
            $pdo->prepare("DELETE FROM password_reset_tokens WHERE account_type='delivery' AND account_id=?")->execute([(int)$id]);
            $pdo->prepare('DELETE FROM delivery_users WHERE id=?')->execute([(int)$id]);
            audit($pdo,(int)$_SESSION['admin']['id'],'delivery_user_deleted',['target_id'=>(int)$id,'email'=>(string)$existing['email'],'name'=>(string)$existing['name']]);
            respond(['ok'=>true]);
        }
        $email=strtolower(trim((string)($data['email']??$existing['email'])));
        $username=strtolower(trim((string)($data['username']??$existing['username'])));
        $name=trim((string)($data['name']??$existing['name']));
        $avatarData=array_key_exists('avatar_data',$data)?normalizeAvatarData($data['avatar_data']):(string)($existing['avatar_data']??'');
        $active=!empty($data['active'])?1:0;
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||!validUsername($username)||mb_strlen($name)<2||mb_strlen($name)>80){
            respond(['error'=>'Revise o nome, o e-mail e o usuário do entregador.'],422);
        }
        $duplicate=$pdo->prepare('SELECT COUNT(*) FROM delivery_users WHERE id<>? AND (lower(email)=? OR lower(username)=?)');
        $duplicate->execute([(int)$id,$email,$username]);
        if((int)$duplicate->fetchColumn()>0)respond(['error'=>'Este e-mail ou usuário já pertence a outra conta de entregador.'],409);
        $stmt=$pdo->prepare('UPDATE delivery_users SET email=?,username=?,name=?,avatar_data=?,active=?,session_version=session_version+1,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$email,$username,$name,$avatarData,$active,(int)$id]);
        audit($pdo,(int)$_SESSION['admin']['id'],'delivery_user_updated',['target_id'=>(int)$id,'email'=>$email,'active'=>$active]);
        respond(['ok'=>true]);
    }
    if ($action === 'admin-deliveries') {
        $rows=$pdo->query("SELECT o.code,o.status,o.created_at,c.name AS customer_name,c.phone,o.address,d.delivery_user_id,u.name AS delivery_name
            FROM orders o JOIN customers c ON c.id=o.customer_id
            LEFT JOIN order_deliveries d ON d.order_id=o.id
            LEFT JOIN delivery_users u ON u.id=d.delivery_user_id
            WHERE o.fulfillment='delivery' AND o.status NOT IN ('Entregue','Cancelado')
            ORDER BY o.id DESC LIMIT 200")->fetchAll();
        $drivers=$pdo->query('SELECT id,name,active FROM delivery_users ORDER BY active DESC,name')->fetchAll();
        respond(['orders'=>$rows,'drivers'=>$drivers]);
    }
    if ($action === 'assign-delivery' && $_SERVER['REQUEST_METHOD']==='POST') {
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $driverId=filter_var($data['delivery_user_id']??null,FILTER_VALIDATE_INT);
        $stmt=$pdo->prepare("SELECT id,status FROM orders WHERE code=? AND fulfillment='delivery'");
        $stmt->execute([$code]);
        $order=$stmt->fetch();
        if (!$order) respond(['error'=>'Pedido de entrega não encontrado.'],404);
        if (in_array((string)$order['status'],['Entregue','Cancelado'],true)) respond(['error'=>'Não é possível alterar a atribuição de um pedido encerrado.'],409);
        if (!$driverId) {
            $previous=$pdo->prepare('SELECT delivery_user_id FROM order_deliveries WHERE order_id=?');
            $previous->execute([(int)$order['id']]);
            $previousDriver=$previous->fetchColumn();
            $pdo->prepare('DELETE FROM order_deliveries WHERE order_id=?')->execute([(int)$order['id']]);
            if ($previousDriver!==false) audit($pdo,(int)$_SESSION['admin']['id'],'delivery_order_unassigned',['code'=>$code,'delivery_user_id'=>(int)$previousDriver]);
            respond(['ok'=>true]);
        }
        $stmt=$pdo->prepare('SELECT id FROM delivery_users WHERE id=? AND active=1');
        $stmt->execute([(int)$driverId]);
        if (!$stmt->fetch()) respond(['error'=>'O entregador não existe ou está desativado.'],404);
        $stmt=$pdo->prepare('SELECT order_id FROM order_deliveries WHERE order_id=?');
        $stmt->execute([(int)$order['id']]);
        if ($stmt->fetch()) {
            $pdo->prepare('UPDATE order_deliveries SET delivery_user_id=?,assigned_by=?,assigned_at=CURRENT_TIMESTAMP WHERE order_id=?')
                ->execute([(int)$driverId,(int)$_SESSION['admin']['id'],(int)$order['id']]);
        } else {
            $pdo->prepare('INSERT INTO order_deliveries(order_id,delivery_user_id,assigned_by) VALUES(?,?,?)')
                ->execute([(int)$order['id'],(int)$driverId,(int)$_SESSION['admin']['id']]);
        }
        audit($pdo,(int)$_SESSION['admin']['id'],'delivery_order_assigned',['code'=>$code,'delivery_user_id'=>(int)$driverId]);
        respond(['ok'=>true]);
    }
    if ($action === 'change-password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $current=(string)($data['current_password']??'');
        $new=(string)($data['new_password']??'');
        if (strlen($new)<12) respond(['error'=>'Use uma senha nova com pelo menos 12 caracteres.'],422);
        $stmt=$pdo->prepare('SELECT password_hash FROM admin_users WHERE id=?');
        $stmt->execute([(int)$_SESSION['admin']['id']]);
        $row=$stmt->fetch();
        if (!$row || !password_verify($current,(string)$row['password_hash'])) respond(['error'=>'A senha atual está incorreta.'],401);
        $stmt=$pdo->prepare('UPDATE admin_users SET password_hash=?,session_version=session_version+1,totp_secret=?,totp_enabled=0,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([password_hash($new,PASSWORD_ARGON2ID),'',(int)$_SESSION['admin']['id']]);
        $_SESSION['admin_session_version']=(int)($_SESSION['admin_session_version']??0)+1;
        audit($pdo,(int)$_SESSION['admin']['id'],'password_changed');
        respond(['ok'=>true]);
    }
    if ($action === 'mfa-status') {
        $stmt=$pdo->prepare('SELECT totp_enabled FROM admin_users WHERE id=?');
        $stmt->execute([(int)$_SESSION['admin']['id']]);
        respond(['enabled'=>(bool)((int)($stmt->fetch()['totp_enabled']??0))]);
    }
    if ($action === 'mfa-setup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $secret=totpSecret();
        $_SESSION['mfa_setup_secret']=$secret;
        $label='A-Lanches:'.rawurlencode((string)$_SESSION['admin']['email']);
        $uri='otpauth://totp/'.rawurlencode($label).'?secret='.$secret.'&issuer='.rawurlencode('AD LANCHES').'&digits=6&period=30';
        respond(['secret'=>$secret,'uri'=>$uri]);
    }
    if ($action === 'mfa-enable' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $secret=(string)($_SESSION['mfa_setup_secret']??'');
        $code=(string)(input()['code']??'');
        if ($secret=== '' || !totpVerify($secret,$code)) respond(['error'=>'Código MFA inválido. Gere um novo cadastro e tente novamente.'],422);
        $stmt=$pdo->prepare('UPDATE admin_users SET totp_secret=?,totp_enabled=1,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$secret,(int)$_SESSION['admin']['id']]);
        unset($_SESSION['mfa_setup_secret']);
        audit($pdo,(int)$_SESSION['admin']['id'],'mfa_enabled');
        respond(['ok'=>true]);
    }
    if ($action === 'mfa-disable' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $stmt=$pdo->prepare('UPDATE admin_users SET totp_secret=?,totp_enabled=0,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute(['',(int)$_SESSION['admin']['id']]);
        audit($pdo,(int)$_SESSION['admin']['id'],'mfa_disabled');
        respond(['ok'=>true]);
    }
    if ($action === 'admin-audit') {
        $rows=$pdo->query('SELECT l.id,l.action,l.details,l.ip_address,l.user_agent,l.created_at,u.email,u.name FROM audit_log l LEFT JOIN admin_users u ON u.id=l.admin_id ORDER BY l.id DESC LIMIT 200')->fetchAll();
        respond(['events'=>$rows]);
    }
    if ($action === 'apply-data-retention' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $count=applyExpiredDataRetention($pdo);
        audit($pdo,(int)$_SESSION['admin']['id'],'lgpd_data_retention_applied',['customers_anonymized'=>$count]);
        respond(['ok'=>true,'customers_anonymized'=>$count]);
    }
    if ($action === 'orders') {
        $archivedFilter=($_GET['archived']??'')==='1'?'o.archived_at IS NOT NULL':'o.archived_at IS NULL';
        $rows = $pdo->query("SELECT o.id,o.code,o.fulfillment,o.address,o.notes,o.total_cents,o.delivery_fee_cents,o.status,o.created_at,o.canceled_at,o.cancellation_reason,o.cancelled_by,o.printed_at,o.archived_at,c.name AS customer_name,c.phone,p.method,p.pay_on_delivery,p.status AS payment_status FROM orders o JOIN customers c ON c.id=o.customer_id JOIN payments p ON p.order_id=o.id WHERE $archivedFilter ORDER BY o.id DESC LIMIT 100")->fetchAll();
        foreach ($rows as &$row) {
            $stmt = $pdo->prepare('SELECT product_name,quantity,unit_price_cents FROM order_items WHERE order_id=?');
            $stmt->execute([$row['id']]);
            $row['items'] = $stmt->fetchAll();
        }
        $printer=$pdo->query('SELECT printer_paper_width_mm,printer_auto_print FROM store_settings WHERE id=1')->fetch()?:[];
        respond(['orders'=>$rows,'printer_settings'=>[
            'printer_paper_width_mm'=>(int)($printer['printer_paper_width_mm']??80),
            'printer_auto_print'=>(bool)($printer['printer_auto_print']??true),
        ]]);
    }
    if ($action === 'whatsapp-webhook' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if(!whatsappWebhookAuthorized())respond(['error'=>'Token do webhook inválido.'],401);
        $payload=input();
        $provider='unknown';
        $externalId='';
        $senderPhone='';
        $senderName='';
        $messageText='';
        $isFromMe=false;

        $event=(string)($payload['event']??'');
        if(str_contains(strtolower($event),'messages')||isset($payload['data']['key'])){
            $provider='evolution';
            $data=$payload['data']??[];
            $key=$data['key']??[];
            $externalId=(string)($key['id']??'');
            $senderPhone=preg_replace('/\D/','',(string)($key['remoteJid']??$data['remoteJid']??''));
            $senderName=(string)($key['pushName']??$data['pushName']??'');
            $isFromMe=!empty($key['fromMe']);
            $message=$data['message']??$payload['message']??[];
            $messageText=(string)($message['conversation']??$message['extendedTextMessage']['text']??$message['imageMessage']['caption']??$message['videoMessage']['caption']??'');
        }else{
            $provider='waha';
            $data=$payload['payload']??$payload['data']??$payload;
            $externalId=(string)($data['id']??$payload['id']??'');
            $senderPhone=preg_replace('/\D/','',(string)($data['from']??$payload['from']??''));
            $senderName=(string)($data['_data']['notifyName']??$data['notifyName']??$payload['_data']['notifyName']??'');
            $messageText=(string)($data['body']??$payload['body']??$data['text']??'');
            $isFromMe=!empty($data['fromMe']);
        }

        if($isFromMe||$senderPhone===''){
            respond(['ok'=>true,'ignored'=>true]);
        }
        if($externalId!=='' ){
            $exists=$pdo->prepare('SELECT id FROM whatsapp_events WHERE external_id=?');
            $exists->execute([$externalId]);
            if($exists->fetch())respond(['ok'=>true,'duplicate'=>true]);
        }
        $stmt=$pdo->prepare('INSERT INTO whatsapp_events(provider,external_id,sender_phone,sender_name,message_text,payload,status) VALUES(?,?,?,?,?,?,\'pending\')');
        $stmt->execute([$provider,$externalId,$senderPhone,$senderName,mb_substr(trim($messageText),0,4000),json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        audit($pdo,null,'whatsapp_message_received',['provider'=>$provider,'phone'=>$senderPhone,'external_id'=>$externalId]);
        respond(['ok'=>true,'event_id'=>(int)$pdo->lastInsertId()],201);
    }
    if ($action === 'whatsapp-events') {
        $rows=$pdo->query("SELECT id,provider,external_id,sender_phone,sender_name,message_text,status,printed_at,created_at FROM whatsapp_events ORDER BY id DESC LIMIT 100")->fetchAll();
        respond(['events'=>$rows]);
    }
    if ($action === 'mark-whatsapp-printed' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id=filter_var(input()['id']??null,FILTER_VALIDATE_INT);
        if(!$id)respond(['error'=>'Evento do WhatsApp inválido.'],422);
        $exists=$pdo->prepare('SELECT id FROM whatsapp_events WHERE id=?');
        $exists->execute([(int)$id]);
        if(!$exists->fetchColumn())respond(['error'=>'Evento do WhatsApp não encontrado.'],404);
        $stmt=$pdo->prepare("UPDATE whatsapp_events SET status='printed',printed_at=CURRENT_TIMESTAMP WHERE id=?");
        $stmt->execute([(int)$id]);
        audit($pdo,(int)$_SESSION['admin']['id'],'whatsapp_message_printed',['event_id'=>(int)$id]);
        respond(['ok'=>true]);
    }
    if ($action === 'delete-whatsapp-event' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id=filter_var(input()['id']??null,FILTER_VALIDATE_INT);
        if(!$id)respond(['error'=>'Evento do WhatsApp inválido.'],422);
        $stmt=$pdo->prepare("DELETE FROM whatsapp_events WHERE id=?");
        $stmt->execute([(int)$id]);
        if($stmt->rowCount()!==1)respond(['error'=>'Evento do WhatsApp não encontrado.'],404);
        audit($pdo,(int)$_SESSION['admin']['id'],'whatsapp_message_deleted',['event_id'=>(int)$id]);
        respond(['ok'=>true]);
    }
    if ($action === 'track') {
        $code = strtoupper(trim((string)($_GET['code'] ?? '')));
        if(publicRequestRateLimited($pdo,'track',30,60))respond(['error'=>'Muitas consultas. Aguarde um minuto e tente novamente.'],429);
        if(!preg_match('/^AL-[A-Z0-9]{6}(?:[A-Z0-9]{6})?$/',$code))respond(['error'=>'Código do pedido inválido.'],422);
        $cancelToken=trim((string)($_SERVER['HTTP_X_ORDER_TOKEN']??''));
        $stmt = $pdo->prepare('SELECT o.code,o.fulfillment,o.total_cents,o.delivery_fee_cents,o.status,o.created_at,o.canceled_at,o.cancellation_reason,o.cancelled_by,o.cancel_token,p.method,p.pay_on_delivery,p.status AS payment_status FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.code=?');
        $stmt->execute([$code]);
        $order = $stmt->fetch();
        if (!$order) respond(['error'=>'Não encontramos esse código. Confere e tenta de novo.'],404);
        $hasOrderToken=$cancelToken!==''&&isset($order['cancel_token'])&&hash_equals((string)$order['cancel_token'],$cancelToken);
        $order['details_available']=$hasOrderToken;
        $order['can_cancel']=$hasOrderToken&&in_array((string)$order['status'],['Recebido','Preparando'],true);
        if($hasOrderToken){
            $stmt = $pdo->prepare('SELECT product_name,quantity FROM order_items WHERE order_id=(SELECT id FROM orders WHERE code=?)');
            $stmt->execute([$code]);
            $order['items'] = $stmt->fetchAll();
        }else{
            foreach(['total_cents','delivery_fee_cents','canceled_at','cancellation_reason','cancelled_by','method','pay_on_delivery','payment_status'] as $privateField)unset($order[$privateField]);
            $order['items']=[];
        }
        unset($order['cancel_token']);
        respond(['order'=>$order]);
    }
    if ($action === 'cancel-order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $cancelToken=trim((string)($data['cancel_token']??''));
        $reason=trim((string)($data['reason']??''));
        $details=trim((string)($data['details']??''));
        if(!preg_match('/^AL-[A-Z0-9]{6}(?:[A-Z0-9]{6})?$/',$code))respond(['error'=>'Código do pedido inválido.'],422);
        if($reason==='')respond(['error'=>'Informe o motivo do cancelamento.'],422);
        if($cancelToken=== '')respond(['error'=>'Confirmação do pedido inválida.'],403);
        $stmt=$pdo->prepare("SELECT o.id,o.status,o.cancel_token,p.status AS payment_status,p.provider,p.provider_payment_id FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.code=?");
        $stmt->execute([$code]);
        $order=$stmt->fetch();
        if(!$order)respond(['error'=>'Pedido não encontrado.'],404);
        if(!hash_equals((string)$order['cancel_token'],$cancelToken))respond(['error'=>'Confirmação do pedido inválida.'],403);
        if(!in_array((string)$order['status'],['Recebido','Preparando'],true))respond(['error'=>'Este pedido não pode mais ser cancelado.'],409);
        if((string)$order['payment_status']==='Confirmado')respond(['error'=>'Pagamento já confirmado. Solicite o cancelamento à loja.'],409);
        $pdo->beginTransaction();
        if(!recordCancellation($pdo,(int)$order['id'],$reason,$details,'customer')){
            $pdo->rollBack();
            respond(['error'=>'Este pedido não pode mais ser cancelado.'],409);
        }
        restoreOrderStock($pdo,(int)$order['id']);
        $pdo->commit();
        $paymentSettled=settleCancelledPayment($pdo,$order,$code);
        respond(['ok'=>true,'status'=>'Cancelado','payment_action_required'=>!$paymentSettled]);
    }
    if ($action === 'payment-webhook') {
        if($_SERVER['REQUEST_METHOD']!=='POST')respond(['error'=>'Método não permitido.'],405);
        $payload=input();
        $paymentId=(string)($payload['data']['id']??$payload['id']??'');
        if(!ctype_digit($paymentId))respond(['error'=>'Evento inválido.'],400);
        $secret=(string)getenv('MERCADO_PAGO_WEBHOOK_SECRET');
        if($secret==='')respond(['error'=>'Webhook do Mercado Pago não configurado.'],503);
        $signature=(string)($_SERVER['HTTP_X_SIGNATURE']??'');
        $requestId=(string)($_SERVER['HTTP_X_REQUEST_ID']??'');
        $parts=[];
        foreach(explode(',',$signature) as $part){[$key,$value]=array_pad(explode('=',trim($part),2),2,'');$parts[$key]=$value;}
        $timestamp=(string)($parts['ts']??'');
        if($requestId===''||!ctype_digit($timestamp))respond(['error'=>'Assinatura inválida.'],401);
        $timestampSeconds=(int)$timestamp>1000000000000?(int)floor((int)$timestamp/1000):(int)$timestamp;
        if(abs(time()-$timestampSeconds)>300)respond(['error'=>'Assinatura expirada.'],401);
        $template='id:'.$paymentId.';request-id:'.$requestId.';ts:'.$timestamp.';';
        $expected=hash_hmac('sha256',$template,$secret);
        if(!hash_equals($expected,strtolower((string)($parts['v1']??''))))respond(['error'=>'Assinatura inválida.'],401);
        $token=(string)getenv('MERCADO_PAGO_ACCESS_TOKEN');
        if($token==='')respond(['error'=>'Mercado Pago não configurado.'],503);
        $ch=curl_init('https://api.mercadopago.com/v1/payments/'.$paymentId);
        curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);
        $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
        $payment=is_string($body)?json_decode($body,true):[];
        if($status<200||$status>=300||!is_array($payment)||(string)($payment['id']??'')!==$paymentId)respond(['error'=>'Não foi possível consultar o pagamento.'],502);
        $code=strtoupper(trim((string)($payment['external_reference']??'')));
        if(!preg_match('/^AL-[A-Z0-9]{6}(?:[A-Z0-9]{6})?$/',$code))respond(['error'=>'Referência de pagamento inválida.'],400);
        $orderStmt=$pdo->prepare('SELECT o.id,o.total_cents,o.status,p.status AS payment_status,p.provider_payment_id FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.code=?');
        $orderStmt->execute([$code]);
        $linkedOrder=$orderStmt->fetch();
        if(!$linkedOrder)respond(['error'=>'Pedido do pagamento não encontrado.'],404);
        $amount=(float)($payment['transaction_amount']??-1);
        $currency=(string)($payment['currency_id']??'BRL');
        if(abs($amount-((int)$linkedOrder['total_cents']/100))>0.001||$currency!=='BRL')respond(['error'=>'Valor ou moeda do pagamento não corresponde ao pedido.'],409);
        $providerStatus=(string)($payment['status']??'');
        $duplicate=$pdo->prepare('SELECT status FROM payment_events WHERE provider_payment_id=? ORDER BY id DESC LIMIT 1');
        $duplicate->execute([$paymentId]);
        $previousEvent=$duplicate->fetch();
        if($previousEvent&&(string)$previousEvent['status']===$providerStatus)respond(['ok'=>true,'status'=>$providerStatus,'duplicate'=>true]);
        $mapped=$providerStatus==='approved'?'Confirmado':($providerStatus==='refunded'||$providerStatus==='charged_back'?'Estornado':(in_array($providerStatus,['rejected','cancelled'],true)?'Cancelado':'Aguardando'));
        $event=$pdo->prepare('INSERT INTO payment_events(provider_payment_id,order_code,status,payload) VALUES(?,?,?,?)');
        $event->execute([$paymentId,$code,$providerStatus,json_encode($payment,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        if($code!==''){
            $stmt=$pdo->prepare('UPDATE payments SET status=?,provider_payment_id=?,updated_at=CURRENT_TIMESTAMP WHERE order_id=(SELECT id FROM orders WHERE code=?)');
            $stmt->execute([$mapped,$paymentId,$code]);
            if((string)$linkedOrder['status']==='Cancelado'&&$providerStatus==='approved'){
                audit($pdo,null,'payment_approved_after_order_cancellation',['code'=>$code,'payment_id'=>$paymentId]);
            }
            $stmt=$pdo->prepare('SELECT provider_checkout_url FROM payments WHERE order_id=(SELECT id FROM orders WHERE code=?)');
            $stmt->execute([$code]);
            $provider=$stmt->fetch();
        }
        respond(['ok'=>true,'status'=>$providerStatus,'payment_action_required'=>(string)$linkedOrder['status']==='Cancelado'&&$providerStatus==='approved']);
    }

    if ($action === 'save-product' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = input();
        $id = null;
        if (isset($data['id']) && $data['id'] !== '' && $data['id'] !== null) {
            $validatedId=filter_var($data['id'],FILTER_VALIDATE_INT);
            if($validatedId===false||$validatedId<1)respond(['error'=>'Produto inválido.'],422);
            $id=(int)$validatedId;
        }
        $name = trim((string)($data['name'] ?? ''));
        $category = trim((string)($data['category'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $price = filter_var($data['price_cents'] ?? null, FILTER_VALIDATE_INT);
        $image = trim((string)($data['image_url'] ?? ''));
        $sort = filter_var($data['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        $stockAlertThreshold=filter_var($data['stock_alert_threshold']??5,FILTER_VALIDATE_INT);
        $stockReason=trim((string)($data['stock_reason']??''));
        $active = !empty($data['active']) ? 1 : 0;
        $isCombo=!empty($data['is_combo']);
        $stockManaged=!$isCombo&&!empty($data['stock_managed']);
        $stockQuantity=null;
        if($stockManaged){
            $stockQuantity=filter_var($data['stock_quantity']??null,FILTER_VALIDATE_INT);
            if($stockQuantity===false||$stockQuantity<0||$stockQuantity>1000000)respond(['error'=>'Informe uma quantidade de estoque entre 0 e 1.000.000.'],422);
        }
        $components=$data['components']??[];
        if(!is_array($components)||count($components)>20)respond(['error'=>'Revise os itens do combo.'],422);
        if(!$isCombo&&count($components)>0)respond(['error'=>'Itens componentes só podem ser informados para combos.'],422);
        $normalizedComponents=[];
        foreach($components as $component){
            if(!is_array($component))respond(['error'=>'Item do combo inválido.'],422);
            $componentId=filter_var($component['product_id']??null,FILTER_VALIDATE_INT);
            $componentQuantity=filter_var($component['quantity']??null,FILTER_VALIDATE_INT);
            if(!$componentId||$componentId<1||$componentQuantity===false||$componentQuantity<1||$componentQuantity>99||isset($normalizedComponents[(int)$componentId])){
                respond(['error'=>'Informe produtos e quantidades válidas para o combo.'],422);
            }
            $normalizedComponents[(int)$componentId]=(int)$componentQuantity;
        }
        if($isCombo&&count($normalizedComponents)<1)respond(['error'=>'Adicione ao menos um produto ao combo.'],422);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || $category === '' || mb_strlen($category) > 60 || mb_strlen($description) > 500) respond(['error'=>'Revise o nome, a categoria e a descrição do produto.'],422);
        if ($price === false || $price < 0 || $price > 10000000) respond(['error'=>'Informe um preço válido.'],422);
        if ($sort === false || $sort < 0 || $sort > 10000) respond(['error'=>'Ordem de exibição inválida.'],422);
        if ($stockAlertThreshold===false || $stockAlertThreshold<0 || $stockAlertThreshold>1000000) respond(['error'=>'Informe um limite de alerta entre 0 e 1.000.000.'],422);
        if (mb_strlen($stockReason)>120) respond(['error'=>'O motivo do ajuste deve ter até 120 caracteres.'],422);
        if (strlen($image) > 500 || !validImageUrl($image)) respond(['error'=>'Use o caminho de uma foto do catálogo ou um endereço HTTPS válido.'],422);
        $pdo->beginTransaction();
        $productExisted=false;
        $previousStockQuantity=null;
        if($id!==null){
            $lockSuffix=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $stmt=$pdo->prepare('SELECT is_combo,stock_quantity FROM products WHERE id=?'.$lockSuffix);
            $stmt->execute([$id]);
            $existing=$stmt->fetch();
            if(!$existing){$pdo->rollBack();respond(['error'=>'Produto não encontrado.'],404);}
            $productExisted=true;
            $previousStockQuantity=$existing['stock_quantity']===null?null:(int)$existing['stock_quantity'];
            $pendingStock=$pdo->prepare("SELECT COUNT(*) FROM order_stock_deductions d JOIN orders o ON o.id=d.order_id WHERE d.product_id=? AND d.restored_at IS NULL AND o.status IN ('Recebido','Preparando','Saiu para entrega','Pronto para retirada')");
            $pendingStock->execute([$id]);
            $hasPendingStock=(int)$pendingStock->fetchColumn()>0;
            $stockQuantityChanged=$stockManaged&&($existing['stock_quantity']===null||(int)$existing['stock_quantity']!==$stockQuantity);
            if($hasPendingStock&&((bool)$existing['is_combo']!==$isCombo||(!$stockManaged&&!$isCombo)||$stockQuantityChanged)){
                $pdo->rollBack();
                respond(['error'=>'Não altere o tipo nem desative o estoque enquanto houver pedidos em andamento usando este produto.'],409);
            }
            if($isCombo){
                $stmt=$pdo->prepare('SELECT COUNT(*) FROM product_components WHERE component_product_id=?');
                $stmt->execute([$id]);
                if((int)$stmt->fetchColumn()>0){
                    $pdo->rollBack();
                    respond(['error'=>'Este produto faz parte de outro combo. Remova-o dos combos antes de alterar seu tipo.'],409);
                }
            }
            if(!$isCombo&&!$stockManaged){
                $stmt=$pdo->prepare('SELECT COUNT(*) FROM product_components WHERE component_product_id=?');
                $stmt->execute([$id]);
                if((int)$stmt->fetchColumn()>0){
                    $pdo->rollBack();
                    respond(['error'=>'Este produto faz parte de um combo. Remova-o dos combos antes de desativar o controle de estoque.'],409);
                }
            }
            $stmt=$pdo->prepare('UPDATE products SET name=?,category=?,description=?,price_cents=?,image_url=?,sort_order=?,active=?,is_combo=?,stock_quantity=?,stock_alert_threshold=? WHERE id=?');
            $stmt->execute([$name,$category,$description,$price,$image,$sort,$active,$isCombo?1:0,$stockQuantity,$stockAlertThreshold,$id]);
        }else{
            $stmt=$pdo->prepare('INSERT INTO products(name,category,description,price_cents,image_url,sort_order,active,is_combo,stock_quantity,stock_alert_threshold) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$name,$category,$description,$price,$image,$sort,$active,$isCombo?1:0,$stockQuantity,$stockAlertThreshold]);
            $id=(int)$pdo->lastInsertId();
        }
        $pdo->prepare('DELETE FROM product_components WHERE combo_product_id=?')->execute([$id]);
        if($isCombo){
            $check=$pdo->prepare('SELECT id,is_combo,stock_quantity FROM products WHERE id=?');
            $insert=$pdo->prepare('INSERT INTO product_components(combo_product_id,component_product_id,quantity) VALUES(?,?,?)');
            foreach($normalizedComponents as $componentId=>$componentQuantity){
                if($componentId===$id){
                    $pdo->rollBack();
                    respond(['error'=>'Um combo não pode conter a si próprio.'],422);
                }
                $check->execute([$componentId]);
                $component=$check->fetch();
                if(!$component){
                    $pdo->rollBack();
                    respond(['error'=>'Um dos produtos escolhidos para o combo não existe.'],422);
                }
                if((int)$component['is_combo']===1){
                    $pdo->rollBack();
                    respond(['error'=>'Um combo só pode conter produtos simples, não outros combos.'],422);
                }
                if($component['stock_quantity']===null){
                    $pdo->rollBack();
                    respond(['error'=>'Ative o controle de estoque de cada produto usado no combo.'],422);
                }
                $insert->execute([$id,$componentId,$componentQuantity]);
            }
        }
        $newStockQuantity=$stockManaged?(int)$stockQuantity:null;
        if(!$productExisted&&$stockManaged&&$newStockQuantity>0){
            recordStockMovement($pdo,(int)$id,'initial',null,$newStockQuantity,$stockReason!==''?$stockReason:'Estoque inicial',null,(string)($_SESSION['admin']['name']??'Administrador'));
        }elseif($productExisted&&$previousStockQuantity!==$newStockQuantity){
            $movementType=$previousStockQuantity===null?'control_enabled':($newStockQuantity===null?'control_disabled':'manual');
            $defaultReason=$movementType==='control_enabled'?'Controle de estoque ativado':($movementType==='control_disabled'?'Controle de estoque desativado':'Ajuste manual');
            recordStockMovement($pdo,(int)$id,$movementType,$previousStockQuantity,$newStockQuantity,$stockReason!==''?$stockReason:$defaultReason,null,(string)($_SESSION['admin']['name']??'Administrador'));
        }
        $pdo->commit();
        audit($pdo,(int)$_SESSION['admin']['id'],'product_saved',['id'=>$id,'name'=>$name,'active'=>$active,'is_combo'=>$isCombo,'stock_quantity'=>$stockQuantity,'components'=>$normalizedComponents]);
        respond(['ok'=>true,'id'=>$id]);
    }

    if ($action === 'delete-product' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id=filter_var(input()['id']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<1)respond(['error'=>'Produto inválido.'],422);
        $stmt=$pdo->prepare('SELECT id,name FROM products WHERE id=?');
        $stmt->execute([(int)$id]);
        $product=$stmt->fetch();
        if(!$product)respond(['error'=>'Produto não encontrado.'],404);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id=?');
        $stmt->execute([(int)$id]);
        if((int)$stmt->fetchColumn()>0)respond(['error'=>'Este produto aparece em pedidos anteriores. Pause-o para removê-lo do cardápio e manter o histórico.'],409);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM order_stock_deductions WHERE product_id=?');
        $stmt->execute([(int)$id]);
        if((int)$stmt->fetchColumn()>0)respond(['error'=>'Este produto foi usado no estoque de pedidos anteriores. Mantenha-o cadastrado para preservar o histórico.'],409);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM stock_movements WHERE product_id=?');
        $stmt->execute([(int)$id]);
        if((int)$stmt->fetchColumn()>0)respond(['error'=>'Este produto tem movimentações de estoque. Pause-o para preservar o histórico.'],409);
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM product_components WHERE component_product_id=?');
        $stmt->execute([(int)$id]);
        if((int)$stmt->fetchColumn()>0)respond(['error'=>'Este produto faz parte de um combo. Remova-o dos combos antes de excluí-lo.'],409);
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM products WHERE id=?')->execute([(int)$id]);
        $pdo->commit();
        audit($pdo,(int)$_SESSION['admin']['id'],'product_deleted',['id'=>(int)$id,'name'=>(string)$product['name']]);
        respond(['ok'=>true]);
    }

    if ($action === 'save-settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = input();
        $name = trim((string)($data['store_name'] ?? ''));
        $tagline = trim((string)($data['tagline'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $whatsapp = trim((string)($data['whatsapp_phone'] ?? $phone));
        if (strlen(preg_replace('/\D/','',$whatsapp)) < 10 || strlen(preg_replace('/\D/','',$whatsapp)) > 15) respond(['error'=>'Informe um WhatsApp com DDI e DDD.'],422);
        $openingSchedule=validateOpeningSchedule($data['opening_schedule']??null);
        $openingScheduleJson=json_encode($openingSchedule,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if ($name === '' || mb_strlen($name) > 80 || mb_strlen($tagline) > 120 || mb_strlen($phone) > 30 || mb_strlen($whatsapp) > 30) respond(['error'=>'Revise os dados da loja.'],422);
        $deliveryFee = filter_var($data['delivery_fee_cents'] ?? 0, FILTER_VALIDATE_INT);
        $minimum = filter_var($data['minimum_order_cents'] ?? 0, FILTER_VALIDATE_INT);
        if ($deliveryFee === false || $minimum === false || $deliveryFee < 0 || $minimum < 0 || $deliveryFee > 10000000 || $minimum > 10000000) respond(['error'=>'Informe uma taxa e um pedido mínimo válidos.'],422);
        $provider=in_array((string)($data['payment_provider']??'none'),['none','mercado_pago'],true)?(string)$data['payment_provider']:'none';
        $sandbox=!empty($data['payment_sandbox'])?1:0;
        $retention=filter_var($data['customer_data_retention_days']??365,FILTER_VALIDATE_INT);
        if($retention===false||$retention<30||$retention>3650)respond(['error'=>'Defina o prazo de retenção entre 30 e 3650 dias.'],422);
        $printerPaperWidth=filter_var($data['printer_paper_width_mm']??80,FILTER_VALIDATE_INT);
        if(!in_array($printerPaperWidth,[58,80],true))respond(['error'=>'Selecione uma largura de papel válida para a impressora.'],422);
        $currentPrinterAutoPrint=(int)$pdo->query('SELECT printer_auto_print FROM store_settings WHERE id=1')->fetchColumn();
        $printerAutoPrint=array_key_exists('printer_auto_print',$data)?(!empty($data['printer_auto_print'])?1:0):($currentPrinterAutoPrint===0?0:1);
        $currentPixSettings=$pdo->query('SELECT pix_key,pix_receiver_name,pix_merchant_city FROM store_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
        $pixKey=array_key_exists('pix_key',$data)?trim((string)$data['pix_key']):(string)($currentPixSettings['pix_key']??'');
        $pixReceiverName=array_key_exists('pix_receiver_name',$data)?trim((string)$data['pix_receiver_name']):(string)($currentPixSettings['pix_receiver_name']??'AD LANCHES');
        $pixMerchantCity=array_key_exists('pix_merchant_city',$data)?trim((string)$data['pix_merchant_city']):(string)($currentPixSettings['pix_merchant_city']??'BRASIL');
        if($pixReceiverName==='')$pixReceiverName='AD LANCHES';
        if($pixMerchantCity==='')$pixMerchantCity='BRASIL';
        if(mb_strlen($pixKey)>77||($pixKey!==''&&preg_match('/[^\x21-\x7E]/',$pixKey)))respond(['error'=>'Informe uma chave PIX válida, sem espaços, com até 77 caracteres.'],422);
        if(mb_strlen($pixReceiverName)>25||mb_strlen($pixMerchantCity)>15)respond(['error'=>'O nome do recebedor deve ter até 25 caracteres e a cidade até 15.'],422);
        $envValues=[];
        foreach(['MERCADO_PAGO_ACCESS_TOKEN','MERCADO_PAGO_PUBLIC_KEY','MERCADO_PAGO_WEBHOOK_SECRET'] as $key){
            $field=strtolower($key);
            if(array_key_exists($field,$data) && trim((string)$data[$field])!=='')$envValues[$key]=trim((string)$data[$field]);
        }
        $clearPaymentCredentials=!empty($data['clear_mercado_pago_credentials']);
        if($clearPaymentCredentials&&$envValues)respond(['error'=>'Informe novas credenciais ou escolha removê-las, não faça as duas ações juntas.'],422);
        if(getenv('VERCEL')==='1'&&($clearPaymentCredentials||$envValues)){
            respond(['error'=>'No Vercel, configure ou remova as credenciais do Mercado Pago nas variáveis de ambiente do projeto.'],409);
        }
        if($clearPaymentCredentials){
            foreach(['MERCADO_PAGO_ACCESS_TOKEN','MERCADO_PAGO_PUBLIC_KEY','MERCADO_PAGO_WEBHOOK_SECRET'] as $key)$envValues[$key]='';
            $provider='none';
        }
        $configuredToken=$envValues['MERCADO_PAGO_ACCESS_TOKEN']??getenv('MERCADO_PAGO_ACCESS_TOKEN');
        if($configuredToken===false)$configuredToken='';
        $configuredToken=(string)$configuredToken;
        if($provider==='mercado_pago'&&trim($configuredToken)===''){
            respond(['error'=>'Configure o Access Token do Mercado Pago antes de habilitar o checkout online.'],422);
        }
        if($envValues)updateEnvValues($envValues);
        $values = [$name,$tagline,$phone,$whatsapp,$openingScheduleJson,!empty($data['is_open'])?1:0,$printerPaperWidth,$printerAutoPrint,!empty($data['delivery_enabled'])?1:0,!empty($data['pickup_enabled'])?1:0,$deliveryFee,$minimum,$pixKey,$pixReceiverName,$pixMerchantCity,!empty($data['pix_enabled'])?1:0,!empty($data['card_enabled'])?1:0,!empty($data['cash_enabled'])?1:0,!empty($data['pay_on_delivery_enabled'])?1:0,$provider,$sandbox,$retention];
        $stmt = $pdo->prepare('UPDATE store_settings SET store_name=?,tagline=?,phone=?,whatsapp_phone=?,opening_schedule=?,is_open=?,printer_paper_width_mm=?,printer_auto_print=?,delivery_enabled=?,pickup_enabled=?,delivery_fee_cents=?,minimum_order_cents=?,pix_key=?,pix_receiver_name=?,pix_merchant_city=?,pix_enabled=?,card_enabled=?,cash_enabled=?,pay_on_delivery_enabled=?,payment_provider=?,payment_sandbox=?,customer_data_retention_days=? WHERE id=1');
        $stmt->execute($values);
        audit($pdo,(int)$_SESSION['admin']['id'],'settings_saved',['store_name'=>$name,'is_open'=>!empty($data['is_open']),'opening_schedule'=>$openingSchedule,'printer_paper_width_mm'=>$printerPaperWidth,'printer_auto_print'=>!empty($printerAutoPrint),'pix_key_configured'=>$pixKey!=='']);
        respond(['ok'=>true,'settings'=>settings($pdo)]);
    }

    if ($action === 'upload-logo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $file=$_FILES['logo']??null;
        if(!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)respond(['error'=>'Selecione um arquivo de logo válido.'],422);
        if((int)$file['size']<1||(int)$file['size']>3*1024*1024)respond(['error'=>'O logo deve ter até 3 MB.'],422);
        $imageInfo=@getimagesize((string)$file['tmp_name']);
        $finfo=new finfo(FILEINFO_MIME_TYPE);
        $mime=$finfo->file((string)$file['tmp_name']);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if(!$imageInfo||!isset($extensions[$mime])||(int)$imageInfo[0]>3000||(int)$imageInfo[1]>3000)respond(['error'=>'Use uma imagem PNG, JPG ou WebP válida, de até 3000×3000 px.'],422);
        if (getenv('ALANCHES_UPLOAD_DRIVER')==='vercel_blob') {
            $token=trim((string)getenv('BLOB_READ_WRITE_TOKEN'));
            $storeId=trim((string)getenv('BLOB_STORE_ID'));
            if ($storeId===''&&preg_match('/^vercel_blob_rw_([^_]+)_/',$token,$match)) $storeId=$match[1];
            $storeId=preg_replace('/^store_/','',$storeId);
            if ($token===''||$storeId===''||!preg_match('/^[A-Za-z0-9_-]+$/D',$storeId)||!function_exists('curl_init')) {
                respond(['error'=>'O armazenamento de logos não está configurado no servidor.'],503);
            }
            $blobPath='store-logos/logo-'.bin2hex(random_bytes(16)).'.'.$extensions[$mime];
            $body=@file_get_contents((string)$file['tmp_name']);
            if ($body===false) {
                $readError=error_get_last();
                error_log('[A Lanches] Logo upload read failed: '.($readError['message']??'unknown error'));
                respond(['error'=>'Não foi possível ler o arquivo de logo.'],500);
            }
            $blobUrl='https://vercel.com/api/blob/?pathname='.rawurlencode($blobPath);
            $curl=curl_init($blobUrl);
            if ($curl===false) respond(['error'=>'Não foi possível iniciar o envio do logo.'],500);
            curl_setopt_array($curl,[
                CURLOPT_CUSTOMREQUEST=>'PUT',
                CURLOPT_POSTFIELDS=>$body,
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_CONNECTTIMEOUT=>5,
                CURLOPT_TIMEOUT=>20,
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER=>[
                    'Authorization: Bearer '.$token,
                    'x-api-blob-request-id: '.$storeId.':'.(int)floor(microtime(true)*1000).':'.bin2hex(random_bytes(8)),
                    'x-api-blob-request-attempt: 0',
                    'x-api-version: 13',
                    'x-vercel-blob-store-id: '.$storeId,
                    'x-vercel-blob-access: public',
                    'x-add-random-suffix: 0',
                    'x-allow-overwrite: 0',
                    'x-content-type: '.$mime,
                    'Content-Type: '.$mime,
                ],
            ]);
            $blobResponse=curl_exec($curl);
            $blobStatus=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $curlError=curl_error($curl);
            curl_close($curl);
            if (!is_string($blobResponse)||$blobStatus<200||$blobStatus>=300) {
                error_log('[A Lanches] Vercel Blob upload failed: HTTP '.$blobStatus.($curlError!==''?' '.$curlError:''));
                respond(['error'=>'Não foi possível salvar o logo no armazenamento online.'],502);
            }
            $blobData=json_decode($blobResponse,true);
            $blobUrl=is_array($blobData)?(string)($blobData['url']??''):'';
            $blobParts=parse_url($blobUrl);
            $blobHost=strtolower((string)($blobParts['host']??''));
            if (!is_array($blobParts)||strtolower((string)($blobParts['scheme']??''))!=='https'
                ||!str_ends_with($blobHost,'.public.blob.vercel-storage.com')) {
                error_log('[A Lanches] Vercel Blob returned an invalid URL.');
                respond(['error'=>'O armazenamento online retornou um endereço inválido para o logo.'],502);
            }
            $logoUrl=$blobUrl;
        } else {
            $logoUrl='/assets/uploads/logo-'.bin2hex(random_bytes(16)).'.'.$extensions[$mime];
            $directory=dirname(__DIR__).'/public/assets/uploads';
            if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory))respond(['error'=>'Não foi possível preparar a pasta de imagens.'],500);
            $destination=dirname(__DIR__).'/public'.$logoUrl;
            if(!move_uploaded_file((string)$file['tmp_name'],$destination))respond(['error'=>'Não foi possível salvar o logo.'],500);
            @chmod($destination,0644);
        }
        $pdo->prepare('UPDATE store_settings SET logo_url=? WHERE id=1')->execute([$logoUrl]);
        audit($pdo,(int)$_SESSION['admin']['id'],'store_logo_uploaded',['mime'=>$mime,'size'=>(int)$file['size']]);
        respond(['ok'=>true,'logo_url'=>$logoUrl,'settings'=>settings($pdo)]);
    }

    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf();
        $config = settings($pdo);
        if (!$config['is_open']) respond(['error'=>'A loja está fechada e não está recebendo pedidos agora.'],409);
        $data = input();
        $customer=customerCurrentUser($pdo);
        if(!$customer&&!empty($data['account_session_required']))respond(['error'=>'Sua sessão da conta expirou. Entre novamente ou atualize a página antes de fazer o pedido.','login_required'=>true],401);
        $name = $customer?(string)$customer['name']:trim((string)($data['customer_name'] ?? ''));
        $phone = $customer?(string)$customer['phone']:trim((string)($data['phone'] ?? ''));
        $fulfillment = (string)($data['fulfillment'] ?? '');
        $address = trim((string)($data['address'] ?? ''));
        $payLater = !empty($data['pay_on_delivery']) ? 1 : 0;
        $method = (string)($data['payment_method'] ?? '');
        $notes = trim((string)($data['notes'] ?? ''));
        $items = $data['items'] ?? [];
        $dataConsent=!empty($data['data_consent']);
        if(!$dataConsent)respond(['error'=>'É necessário autorizar o uso dos dados para processar o pedido.'],422);
        $phoneDigits=preg_replace('/\D/', '', $phone);
        $nameLength=strlen(trim($name));
        if ($nameLength < 2 || $nameLength > 80 || strlen((string)$phoneDigits) < 8) respond(['error'=>'Informe seu nome e um telefone válido.'],422);
        if (!in_array($fulfillment,['delivery','pickup'],true)) respond(['error'=>'Escolha entrega ou retirada.'],422);
        if ($fulfillment === 'delivery' && !$config['delivery_enabled']) respond(['error'=>'A loja não está aceitando pedidos para entrega agora.'],409);
        if ($fulfillment === 'pickup' && !$config['pickup_enabled']) respond(['error'=>'A loja não está aceitando pedidos para retirada agora.'],409);
        if ($fulfillment === 'delivery' && mb_strlen($address) < 5) respond(['error'=>'Informe o endereço de entrega.'],422);
        $pixDirectAvailable=!empty($config['pix_enabled'])&&trim((string)($config['pix_key']??''))!=='';
        $mercadoPagoAvailable=($config['payment_provider']??'none')==='mercado_pago'&&mercadoPagoConfigured();
        $enabledMethods = [];
        if (!empty($config['pix_enabled'])&&($pixDirectAvailable||$mercadoPagoAvailable)) $enabledMethods[] = 'pix';
        if (!empty($config['card_enabled'])&&$mercadoPagoAvailable) $enabledMethods[] = 'cartao';
        if ($config['cash_enabled']) $enabledMethods[] = 'dinheiro';
        if ($payLater && !$config['pay_on_delivery_enabled']) respond(['error'=>'Pagamento no recebimento não está disponível.'],409);
        if ($payLater && !$config['cash_enabled']) respond(['error'=>'Dinheiro não está disponível para pagamento no recebimento.'],409);
        if (!$payLater && !in_array($method,$enabledMethods,true)) respond(['error'=>'Escolha uma forma de pagamento disponível.'],422);
        if ($payLater) $method = 'dinheiro';
        if (!is_array($items) || count($items) < 1 || count($items) > 30) respond(['error'=>'Seu carrinho está vazio ou tem itens demais.'],422);
        $products = [];
        foreach ($items as $item) {
            if (!is_array($item)) respond(['error'=>'Item de pedido inválido.'],422);
            $id = filter_var($item['id'] ?? null,FILTER_VALIDATE_INT);
            $qty = filter_var($item['quantity'] ?? null,FILTER_VALIDATE_INT);
            if (!$id || !$qty || $qty < 1 || $qty > 20) respond(['error'=>'Quantidade de item inválida.'],422);
            $stmt = $pdo->prepare('SELECT id,name,price_cents,is_combo,stock_quantity FROM products WHERE id=? AND active=1');
            $stmt->execute([$id]);
            $product = $stmt->fetch();
            if (!$product) respond(['error'=>'Um item do cardápio não está mais disponível.'],422);
            $product['quantity'] = $qty;
            $products[] = $product;
        }
        $componentsByCombo=[];
        foreach(productComponentRows($pdo) as $component)$componentsByCombo[(int)$component['combo_product_id']][]=$component;
        $stockDemand=[];
        $stockLevels=[];
        foreach($products as $product){
            $quantity=(int)$product['quantity'];
            if((int)$product['is_combo']===1){
                $parts=$componentsByCombo[(int)$product['id']]??[];
                if(!$parts)respond(['error'=>'Este combo está sem produtos definidos. Avise a loja.'],409);
                foreach($parts as $part){
                    if((int)$part['is_combo']===1||$part['stock_quantity']===null){
                        respond(['error'=>'O estoque dos produtos deste combo ainda não foi configurado. Avise a loja.'],409);
                    }
                    $componentId=(int)$part['component_product_id'];
                    $stockDemand[$componentId]=($stockDemand[$componentId]??0)+$quantity*(int)$part['quantity'];
                    $stockLevels[$componentId]=(int)$part['stock_quantity'];
                }
            }elseif($product['stock_quantity']!==null){
                $productId=(int)$product['id'];
                $stockDemand[$productId]=($stockDemand[$productId]??0)+$quantity;
                $stockLevels[$productId]=(int)$product['stock_quantity'];
            }
        }
        ksort($stockDemand,SORT_NUMERIC);
        foreach($stockDemand as $productId=>$quantity){
            if(($stockLevels[$productId]??0)<$quantity)respond(['error'=>'Estoque insuficiente para concluir o pedido. Atualize o cardápio e tente novamente.'],409);
        }
        $subtotal = array_sum(array_map(fn($p)=>(int)$p['price_cents']*(int)$p['quantity'],$products));
        if ($subtotal < $config['minimum_order_cents']) respond(['error'=>'O pedido mínimo é ' . number_format($config['minimum_order_cents']/100,2,',','.') . '.'],422);
        $fee = $fulfillment === 'delivery' ? $config['delivery_fee_cents'] : 0;
        $total = $subtotal + $fee;
        $code = 'AL-' . strtoupper(bin2hex(random_bytes(6)));
        $cancelToken=bin2hex(random_bytes(24));
        $checkoutUrl='';
        $providerId='';
        $manualPix=!$payLater&&$method==='pix'&&$pixDirectAvailable;
        if (!$payLater && in_array($method,['pix','cartao'],true)) {
            if(!$manualPix){
                if (!$mercadoPagoAvailable) {
                    respond(['error'=>'Pagamento online indisponível. Configure o Mercado Pago ou escolha pagar na entrega.'],503);
                }
                $returnUrl=paymentReturnUrl($code);
                if($returnUrl==='')respond(['error'=>'Configure PUBLIC_BASE_URL com o endereço HTTPS público da loja para habilitar o pagamento online.'],503);
                $preferenceItems=[];
                foreach($products as $product)$preferenceItems[]=['name'=>$product['name'],'quantity'=>$product['quantity'],'unit_price_cents'=>$product['price_cents']];
                $preference=mercadoPagoPreference(['code'=>$code],$preferenceItems,$returnUrl,$fee,(bool)$config['payment_sandbox']);
                if (!is_array($preference) || empty($preference['id'])) {
                    respond(['error'=>'Não foi possível iniciar o pagamento. Tente novamente ou escolha pagar na entrega.'],502);
                }
                $providerId=(string)$preference['id'];
                $checkoutUrl=(bool)$config['payment_sandbox']&&isset($preference['sandbox_init_point'])
                    ?(string)$preference['sandbox_init_point']
                    :(string)($preference['init_point']??'');
                if($checkoutUrl==='')respond(['error'=>'O provedor não retornou o checkout de pagamento.'],502);
            }
        }
        $pdo->beginTransaction();
        if(!reserveProductStock($pdo,$stockDemand)){
            $pdo->rollBack();
            respond(['error'=>'O estoque acabou enquanto você montava o pedido. Atualize o cardápio e tente novamente.'],409);
        }
        $retentionDays=max(30,min(3650,(int)($config['customer_data_retention_days']??365)));
        $retentionUntil=date('Y-m-d H:i:s',strtotime('+'.$retentionDays.' days'));
        if($customer){
            $stmt=$pdo->prepare("SELECT id FROM customers WHERE id=? AND email=? AND password_hash IS NOT NULL AND session_version=?");
            $stmt->execute([$customer['id'],$customer['email'],(int)($_SESSION['customer_session_version']??-1)]);
            if(!$stmt->fetchColumn()){ $pdo->rollBack();clearCustomerSession();respond(['error'=>'Sua sessão expirou. Entre novamente para fazer o pedido.','login_required'=>true],401); }
            $stmt=$pdo->prepare('UPDATE customers SET address=?,data_retention_until=? WHERE id=?');
            $stmt->execute([$fulfillment==='delivery'?$address:null,$retentionUntil,$customer['id']]);
            $customerId=(int)$customer['id'];
        }else{
            $stmt = $pdo->prepare('INSERT INTO customers(name,phone,address,consent_given,consented_at,privacy_policy_version,data_retention_until) VALUES(?,?,?,?,?,?,?)');
            $stmt->execute([$name,$phone,$fulfillment==='delivery'?$address:null,1,date('Y-m-d H:i:s'),'1.0',$retentionUntil]);
            $customerId = (int)$pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('INSERT INTO orders(code,customer_id,fulfillment,address,notes,total_cents,delivery_fee_cents,cancel_token) VALUES(?,?,?,?,?,?,?,?)');
        $stmt->execute([$code,$customerId,$fulfillment,$fulfillment==='delivery'?$address:null,mb_substr($notes,0,240),$total,$fee,$cancelToken]);
        $orderId = (int)$pdo->lastInsertId();
        $line = $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,quantity,unit_price_cents) VALUES(?,?,?,?,?)');
        foreach ($products as $product) $line->execute([$orderId,$product['id'],$product['name'],$product['quantity'],$product['price_cents']]);
        $deduction=$pdo->prepare('INSERT INTO order_stock_deductions(order_id,product_id,quantity) VALUES(?,?,?)');
        $levelQuery=$pdo->prepare('SELECT stock_quantity FROM products WHERE id=?');
        foreach($stockDemand as $productId=>$quantity){
            $deduction->execute([$orderId,(int)$productId,(int)$quantity]);
            $levelQuery->execute([(int)$productId]);
            $afterValue=$levelQuery->fetchColumn();
            if($afterValue===false||$afterValue===null)throw new RuntimeException('O estoque reservado não está disponível para registrar a movimentação.');
            $after=(int)$afterValue;
            $before=$after+(int)$quantity;
            recordStockMovement($pdo,(int)$productId,'order_reserved',$before,$after,'Reserva de estoque do pedido.',(string)$code,'Pedido online');
        }
        $paymentStatus = $payLater ? 'Pagar na entrega' : 'Aguardando';
        $stmt = $pdo->prepare('INSERT INTO payments(order_id,method,pay_on_delivery,status) VALUES(?,?,?,?)');
        $stmt->execute([$orderId,$method,$payLater,$paymentStatus]);
        $pdo->commit();
        if ($providerId!=='' && $checkoutUrl!=='' ) {
            $stmt=$pdo->prepare('UPDATE payments SET provider=?,provider_payment_id=?,provider_checkout_url=? WHERE order_id=?');
            $stmt->execute(['mercado_pago',$providerId,$checkoutUrl,$orderId]);
        }
        $response=['ok'=>true,'code'=>$code,'cancel_token'=>$cancelToken,'subtotal_cents'=>$subtotal,'delivery_fee_cents'=>$fee,'total_cents'=>$total,'payment_status'=>$paymentStatus,'checkout_url'=>$checkoutUrl,'manual_pix'=>$manualPix];
        if($manualPix){
            $response['pix_key']=(string)$config['pix_key'];
            $response['pix_receiver_name']=(string)($config['pix_receiver_name']??'AD LANCHES');
            $response['pix_merchant_city']=(string)($config['pix_merchant_city']??'BRASIL');
        }
        respond($response,201);
    }

    if ($action === 'update-status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = input();
        $code = strtoupper(trim((string)($data['code'] ?? '')));
        $status = (string)($data['status'] ?? '');
        if (!in_array($status,['Recebido','Preparando','Saiu para entrega','Pronto para retirada','Entregue','Cancelado'],true)) respond(['error'=>'Status inválido.'],422);
        $stmt=$pdo->prepare('SELECT o.id,o.status,o.fulfillment,p.status AS payment_status,p.provider,p.provider_payment_id FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.code=?');
        $stmt->execute([$code]);
        $order=$stmt->fetch();
        if(!$order)respond(['error'=>'Pedido não encontrado.'],404);
        if($status==='Cancelado'){
            if(!in_array((string)$order['status'],['Recebido','Preparando','Saiu para entrega','Pronto para retirada'],true))respond(['error'=>'Este pedido não pode mais ser cancelado.'],409);
            $reason=trim((string)($data['reason']??'administracao'));
            $details=trim((string)($data['details']??'Cancelamento pela administração'));
            $pdo->beginTransaction();
            if(!recordCancellation($pdo,(int)$order['id'],$reason,$details,'store')){
                $pdo->rollBack();
                respond(['error'=>'Este pedido não pode mais ser cancelado.'],409);
            }
            restoreOrderStock($pdo,(int)$order['id']);
            $pdo->commit();
            audit($pdo,(int)$_SESSION['admin']['id'],'order_cancelled',['code'=>$code,'reason'=>$reason,'details'=>$details]);
            $paymentSettled=settleCancelledPayment($pdo,$order,$code);
            respond(['ok'=>true,'payment_action_required'=>!$paymentSettled]);
        }
        $current=(string)$order['status'];
        $nextStatuses=$order['fulfillment']==='delivery'
            ?['Recebido'=>'Preparando','Preparando'=>'Saiu para entrega','Saiu para entrega'=>'Entregue']
            :['Recebido'=>'Preparando','Preparando'=>'Pronto para retirada','Pronto para retirada'=>'Entregue'];
        if(($nextStatuses[$current]??null)!==$status){
            respond(['error'=>'Esta mudança de status não é permitida para a etapa atual do pedido.'],409);
        }
        $stmt = $pdo->prepare('UPDATE orders SET status=? WHERE id=? AND status=?');
        $stmt->execute([$status,(int)$order['id'],$current]);
        if($stmt->rowCount()!==1)respond(['error'=>'O pedido foi alterado por outra pessoa. Atualize a fila e tente novamente.'],409);
        audit($pdo,(int)$_SESSION['admin']['id'],'order_status_updated',['code'=>$code,'from'=>(string)$order['status'],'to'=>$status]);
        respond(['ok'=>true]);
    }
    if ($action === 'mark-printed' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $stmt=$pdo->prepare("UPDATE orders SET printed_at=CURRENT_TIMESTAMP WHERE code=?");
        $stmt->execute([$code]);
        if(!(int)$pdo->query('SELECT COUNT(*) FROM orders WHERE code='.$pdo->quote($code))->fetchColumn())respond(['error'=>'Pedido não encontrado.'],404);
        audit($pdo,(int)$_SESSION['admin']['id'],'order_printed',['code'=>$code]);
        respond(['ok'=>true]);
    }
    if ($action === 'delete-order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $stmt=$pdo->prepare("SELECT id,status,archived_at FROM orders WHERE code=?");
        $stmt->execute([$code]);
        $order=$stmt->fetch();
        if(!$order)respond(['error'=>'Pedido não encontrado.'],404);
        if((string)$order['status']!=='Cancelado')respond(['error'=>'Arquive pedidos apenas depois de cancelados.'],409);
        if($order['archived_at']!==null)respond(['error'=>'Este pedido já está arquivado.'],409);
        $update=$pdo->prepare('UPDATE orders SET archived_at=CURRENT_TIMESTAMP WHERE id=? AND archived_at IS NULL');
        $update->execute([(int)$order['id']]);
        if($update->rowCount()!==1)respond(['error'=>'O pedido já foi arquivado. Atualize a fila e tente novamente.'],409);
        audit($pdo,(int)$_SESSION['admin']['id'],'order_archived',['code'=>$code]);
        respond(['ok'=>true]);
    }
    if ($action === 'restore-order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data=input();
        $code=strtoupper(trim((string)($data['code']??'')));
        $stmt=$pdo->prepare('SELECT id,status,archived_at FROM orders WHERE code=?');
        $stmt->execute([$code]);
        $order=$stmt->fetch();
        if(!$order)respond(['error'=>'Pedido não encontrado.'],404);
        if((string)$order['status']!=='Cancelado'||$order['archived_at']===null)respond(['error'=>'Este pedido não pode ser restaurado.'],409);
        $update=$pdo->prepare('UPDATE orders SET archived_at=NULL WHERE id=? AND archived_at IS NOT NULL');
        $update->execute([(int)$order['id']]);
        if($update->rowCount()!==1)respond(['error'=>'O pedido já foi restaurado. Atualize a fila e tente novamente.'],409);
        audit($pdo,(int)$_SESSION['admin']['id'],'order_restored',['code'=>$code]);
        respond(['ok'=>true]);
    }
    if ($action === 'update-payment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = input();
        $code = strtoupper(trim((string)($data['code'] ?? '')));
        $status = (string)($data['status'] ?? '');
        if (!in_array($status,['Aguardando','Confirmado','Pagar na entrega','Estornado','Cancelado'],true)) respond(['error'=>'Status de pagamento inválido.'],422);
        $stmt = $pdo->prepare('UPDATE payments SET status=?,updated_at=CURRENT_TIMESTAMP WHERE order_id=(SELECT id FROM orders WHERE code=?)');
        $stmt->execute([$status,$code]);
        if (!(int)$pdo->query('SELECT COUNT(*) FROM orders WHERE code=' . $pdo->quote($code))->fetchColumn()) respond(['error'=>'Pedido não encontrado.'],404);
        audit($pdo,(int)$_SESSION['admin']['id'],'payment_status_updated',['code'=>$code,'to'=>$status]);
        respond(['ok'=>true]);
    }
    respond(['error'=>'Ação desconhecida.'],404);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[A Lanches] ' . $error->getMessage());
    respond(['error'=>'Não foi possível concluir agora. Tente novamente.'],500);
}
