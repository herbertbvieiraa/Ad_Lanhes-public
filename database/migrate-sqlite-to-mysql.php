<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/database-connection.php';

$targetDsn=trim((string)getenv('ALANCHES_DATABASE_DSN'));
$targetUser=getenv('ALANCHES_DATABASE_USER');
$targetPassword=getenv('ALANCHES_DATABASE_PASSWORD');
$sourceDsn=trim((string)getenv('ALANCHES_SOURCE_DATABASE_DSN'));
if ($targetDsn===''||!str_starts_with($targetDsn,'mysql:')) {
    fwrite(STDERR,"Configure ALANCHES_DATABASE_DSN com o DSN MySQL de destino.\n");
    exit(2);
}
if ($sourceDsn==='') $sourceDsn='sqlite:' . __DIR__ . '/alanches.sqlite';
if (str_starts_with($sourceDsn,'sqlite:')) {
    $sourcePath=substr($sourceDsn,7);
    if ($sourcePath!==':memory:'&&!is_file($sourcePath)) {
        fwrite(STDERR,"O arquivo de origem SQLite não existe; a migração foi cancelada.\n");
        exit(2);
    }
}

try {
    $source=new PDO($sourceDsn,null,null,[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $target=openConfiguredDatabase($targetDsn,$targetUser===false?null:$targetUser,$targetPassword===false?null:$targetPassword);
    $target->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $target->exec("SET time_zone = '+00:00'");

    $schema=@file_get_contents(__DIR__ . '/schema.mysql.sql');
    if (!is_string($schema)) throw new RuntimeException('Não foi possível ler database/schema.mysql.sql.');
    foreach (preg_split('/;\s*(?:\r?\n|$)/',trim($schema)) as $statement) {
        if (trim($statement)!=='') $target->exec($statement);
    }

    $tables=[
        'products','stock_movements','product_components','customers','orders','order_items','order_stock_deductions','payments','store_settings',
        'admin_users','delivery_users','order_deliveries','account_invites','password_reset_tokens',
        'audit_log','login_attempts','customer_login_attempts','payment_events','api_rate_limits',
        'whatsapp_events','cancellations',
    ];
    $source->beginTransaction();
    $sourceTables=array_column($source->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(), 'name');
    foreach (['products','store_settings'] as $requiredTable) {
        if (!in_array($requiredTable,$sourceTables,true)) throw new RuntimeException('O banco SQLite de origem não tem o esquema esperado.');
    }
    $target->beginTransaction();
    $migrated=[];
    foreach ($tables as $table) {
        if (!in_array($table,$sourceTables,true)) {
            $migrated[$table]=0;
            continue;
        }
        $count=(int)$target->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
        if ($count!==0) throw new RuntimeException('O banco MySQL de destino precisa estar vazio antes da migração.');

        $columnQuery=$target->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ordinal_position');
        $columnQuery->execute([$table]);
        $targetColumns=array_column($columnQuery->fetchAll(),'column_name');
        $sortColumns=[
            'product_components'=>['combo_product_id','component_product_id'],
            'order_stock_deductions'=>['order_id','product_id'],
            'order_deliveries'=>['order_id'],
        ];
        $orderBy=array_map(static fn(string $column): string=>'"'.$column.'"',$sortColumns[$table]??['id']);
        $sourceRows=$source->query('SELECT * FROM "' . $table . '" ORDER BY ' . implode(',',$orderBy));
        $inserted=0;
        while ($row=$sourceRows->fetch()) {
            $columns=array_values(array_intersect(array_keys($row),$targetColumns));
            if (!$columns) continue;
            $quotedColumns=array_map(static fn(string $column): string=>'`'.$column.'`',$columns);
            $placeholders=implode(',',array_fill(0,count($columns),'?'));
            $insert=$target->prepare('INSERT INTO `' . $table . '` (' . implode(',',$quotedColumns) . ') VALUES (' . $placeholders . ')');
            $insert->execute(array_map(static fn(string $column)=>$row[$column],$columns));
            $inserted++;
        }
        $migrated[$table]=$inserted;
    }
    $target->commit();
    $source->commit();
    foreach ($migrated as $table=>$count) fwrite(STDOUT,$table . ': ' . $count . " registros\n");
    fwrite(STDOUT,"Migração concluída. Revise o catálogo e os pedidos no painel antes de liberar o site.\n");
} catch (Throwable $error) {
    if (isset($target)&&$target instanceof PDO&&$target->inTransaction()) $target->rollBack();
    if (isset($source)&&$source instanceof PDO&&$source->inTransaction()) $source->rollBack();
    fwrite(STDERR,'Migração interrompida: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
