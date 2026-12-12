<?php
declare(strict_types=1);

function openConfiguredDatabase(string $dsn, ?string $username=null, ?string $password=null): PDO {
    $options=[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ];
    if (str_starts_with($dsn,'mysql:')) {
        if (!extension_loaded('pdo_mysql')) throw new RuntimeException('Habilite a extensão PDO MySQL no PHP.');
        $options[PDO::ATTR_EMULATE_PREPARES]=false;
        $attributes=substr($dsn,strpos($dsn,':')+1);
        $host='localhost';
        if (preg_match('/(?:^|;)host=([^;]+)/i',$attributes,$match)) $host=strtolower(trim($match[1]));
        $isLocal=in_array($host,['localhost','127.0.0.1','::1'],true);
        $sslCa=trim((string)getenv('ALANCHES_DATABASE_SSL_CA'));
        if (!$isLocal&&$sslCa==='') throw new RuntimeException('Configure o certificado TLS do MySQL remoto.');
        if ($sslCa!=='') {
            if (!is_file($sslCa)||!is_readable($sslCa)) throw new RuntimeException('O certificado TLS do MySQL não pode ser lido.');
            if (!defined('PDO::MYSQL_ATTR_SSL_CA')) throw new RuntimeException('A instalação do PHP não oferece configuração TLS para PDO MySQL.');
            $options[constant('PDO::MYSQL_ATTR_SSL_CA')]=$sslCa;
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')]=true;
            } elseif (!$isLocal) {
                throw new RuntimeException('A instalação do PHP não pode verificar o certificado TLS do MySQL remoto.');
            }
        }
    }
    return new PDO($dsn,$username,$password,$options);
}
