<?php
declare(strict_types=1);

function loadAppEnvironment(): void {
    $envFile=dirname(__DIR__) . '/.env';
    if (!is_readable($envFile)) return;
    foreach(file($envFile,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line) {
        $line=trim($line);
        if ($line=== '' || str_starts_with($line,'#') || !str_contains($line,'=')) continue;
        [$key,$value]=array_map('trim',explode('=',ltrim($line,'export '),2));
        $value=trim($value," \t\n\r\0\x0B\"'");
        if ($key!== '' && getenv($key)===false) putenv($key.'='.$value);
    }
}
