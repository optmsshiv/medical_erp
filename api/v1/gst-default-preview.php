<?php
session_start();
require dirname(__DIR__,2).'/middleware/tenant.php';
require dirname(__DIR__,2).'/core/Auth.php';
require dirname(__DIR__,2).'/core/Json.php';
require_once dirname(__DIR__,2).'/core/MenuGate.php';
require_once dirname(__DIR__,2).'/core/GstDefault.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
MenuGate::requireLabel('Tax Settings');
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') Json::error('Method not allowed.',405);
try {
 $pdo=Tenant::db();$config=GstDefault::config($pdo);
 $count=(int)$pdo->query('SELECT COUNT(*) FROM medicines WHERE gst_rate IS NULL')->fetchColumn();
 header('Cache-Control: no-store');Json::ok(['data'=>['enabled'=>$config['enabled'],'rate'=>$config['rate'],'affected'=>$count]]);
} catch(Throwable $e) { error_log('[gst default preview] '.$e->getMessage()); Json::error('Unable to review the default GST impact.',503); }
