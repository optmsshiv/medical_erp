<?php
session_start();
require dirname(__DIR__,2).'/middleware/tenant.php';
require dirname(__DIR__,2).'/core/Auth.php';
require dirname(__DIR__,2).'/core/Json.php';
require_once dirname(__DIR__,2).'/core/WholesaleTax.php';
if (!Auth::check()) Json::error('Not authenticated.',401);
if ($_SERVER['REQUEST_METHOD']!=='GET') Json::error('Method not allowed.',405);
$id=(int)($_GET['customer_id']??0); if (!$id) Json::error('Select a customer.',422);
try { Json::ok(['data'=>WholesaleTax::context(Tenant::db(),$id)]); } catch (DomainException $e) { Json::error($e->getMessage(),422); } catch (Throwable $e) { error_log('[wholesale-tax-context] '.$e->getMessage()); Json::error('Could not determine wholesale tax. Contact the administrator.',503); }
