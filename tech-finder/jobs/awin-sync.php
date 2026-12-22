<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/awin-catalog.php';
try{
    $r=tf_awin_catalog_sync(tf_manual_pdo());
    echo 'Awin/KaBuM!: '.$r['active']." produtos ativos; sincronização UTC ".$r['last_sync']."\n";
}catch(Throwable $e){
    // Never output a private URL or database details in a cron log.
    fwrite(STDERR,"Awin/KaBuM!: sincronização não concluída; catálogo anterior preservado.\n");
    exit(1);
}
