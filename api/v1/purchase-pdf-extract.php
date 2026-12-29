<?php
session_start();
require dirname(__DIR__, 2) . '/middleware/tenant.php';
require dirname(__DIR__, 2) . '/core/Auth.php';
require dirname(__DIR__, 2) . '/core/Json.php';
require_once dirname(__DIR__, 2) . '/core/MenuGate.php';
if (!Auth::check()) Json::error('Not authenticated.', 401);
MenuGate::requireLabel('New Purchase');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') Json::error('Method not allowed.', 405);
if (!isset($_SESSION['purchase_pdf_csrf'], $_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['purchase_pdf_csrf'], $_POST['csrf'])) Json::error('Session expired. Refresh the purchase page and try again.', 403);
$f=$_FILES['pdf'] ?? null;
if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) Json::error('PDF upload failed. Check the server upload limit and try again.', 422);
if (($f['size'] ?? 0) < 5 || $f['size'] > 15*1024*1024 || !is_uploaded_file($f['tmp_name'])) Json::error('Choose a PDF up to 15 MB.', 422);
$fh=fopen($f['tmp_name'],'rb'); $sig=$fh ? fread($fh,5) : ''; if($fh) fclose($fh);
if ($sig !== '%PDF-') Json::error('This file is not a valid PDF.', 422);
$root=dirname(__DIR__,2); $autoload=$root.'/vendor/autoload.php';
if (!is_file($autoload)) Json::error('Google Document AI library is not installed on the server.',503);
require_once $autoload;
if (!class_exists('Google\\Cloud\\DocumentAI\\V1\\Client\\DocumentProcessorServiceClient')) Json::error('Google Document AI library is not installed on the server.',503);
$project=trim((string)getenv('DOCUMENT_AI_PROJECT')); $location=trim((string)getenv('DOCUMENT_AI_LOCATION')); $processor=trim((string)getenv('DOCUMENT_AI_PROCESSOR'));
if (!preg_match('/^[a-z0-9][a-z0-9-]{3,61}[a-z0-9]$|^[0-9]{5,20}$/',$project) || !preg_match('/^[a-z][a-z0-9-]{1,30}$/',$location) || !preg_match('/^[a-z0-9]{5,64}$/',$processor)) Json::error('Document AI processor is not configured on the server.',503);
$stage='credentials';
try {
    $cred=(string)getenv('GOOGLE_APPLICATION_CREDENTIALS');
    if ($cred!=='' && (!is_file($cred) || !is_readable($cred))) throw new RuntimeException('Credentials file inaccessible');
    $stage='read-upload';
    $contents=file_get_contents($f['tmp_name']);
    if ($contents===false) throw new RuntimeException('Cannot read upload');
    $stage='client-init';
    $client = new Google\Cloud\DocumentAI\V1\Client\DocumentProcessorServiceClient(['apiEndpoint'=>$location.'-documentai.googleapis.com','transport'=>'rest','disableRetries'=>true]);
    $stage='request-build';
    $raw=(new Google\Cloud\DocumentAI\V1\RawDocument())->setContent($contents)->setMimeType('application/pdf'); unset($contents);
    $request=(new Google\Cloud\DocumentAI\V1\ProcessRequest())->setName("projects/{$project}/locations/{$location}/processors/{$processor}")->setRawDocument($raw);
    $stage='process-request';
    $response=$client->processDocument($request); $document=$response->getDocument();
    if (!$document) throw new RuntimeException('No document returned');
    $stage='response-parse';
    $decoded=json_decode($document->serializeToJsonString(),true);
    if (!is_array($decoded)) throw new RuntimeException('Invalid response');
    $rawText=(string)($decoded['text']??''); $text=mb_substr($rawText,0,100000);
    $entities=(array)($decoded['entities']??[]); if(count($entities)>500) throw new RuntimeException('Too many extracted entities');
    // Optional structured tables: never invent cells where spans or text anchors are unclear.
    $tables=[]; $tableCells=0; $fullLength=mb_strlen($rawText,'UTF-8');
    $cellText=static function(array $cell) use ($rawText,$fullLength): ?string {
        if ((int)($cell['rowSpan']??1)>1 || (int)($cell['colSpan']??1)>1) return null;
        $anchor=$cell['layout']['textAnchor']??[];
        if (!empty($anchor['content']) && is_string($anchor['content'])) return mb_substr(trim($anchor['content']),0,1000,'UTF-8');
        $segments=$anchor['textSegments']??[]; if(!is_array($segments) || count($segments)>10) return null; $out='';
        foreach($segments as $seg){ $start=(int)($seg['startIndex']??0);$end=(int)($seg['endIndex']??0); if($start<0 || $end<$start || $end>$fullLength || $end-$start>1000)return null; $out.=mb_substr($rawText,$start,$end-$start,'UTF-8'); }
        return trim($out);
    };
    $pages=(array)($decoded['pages']??[]);if(count($pages)>30)throw new RuntimeException('Too many pages');
    foreach($pages as $page){foreach((array)($page['tables']??[]) as $table){
        if(count($tables)>=30)throw new RuntimeException('Too many tables');
        $heads=[];$body=[];$usable=true;
        foreach(['headerRows'=>'heads','bodyRows'=>'body'] as $key=>$target) foreach((array)($table[$key]??[]) as $row){
            $cells=(array)($row['cells']??[]);if(count($cells)>40) { $usable=false;break 2; }
            $out=[];foreach($cells as $cell){if(++$tableCells>10000)throw new RuntimeException('Too many table cells');$value=$cellText((array)$cell);if($value===null){$usable=false;break 3;}$out[]=$value;}
            if($target==='heads')$heads[]=$out;else $body[]=$out;
            if(count($body)>500){$usable=false;break 2;}
        }
        if($usable && $heads && $body)$tables[]=['headers'=>$heads,'rows'=>$body];
    }}
    // Only the OCR response returns to the authenticated reviewer; no server file is retained.
    header('Cache-Control: no-store'); Json::ok(['data'=>['text'=>$text,'entities'=>$entities,'tables'=>$tables,'textTruncated'=>mb_strlen($rawText)>100000]]);
} catch (Throwable $e) {
    error_log('[purchase-pdf-extract] stage='.$stage.' exception='.get_class($e));
    Json::error('Could not process this PDF. Check Document AI setup, permissions, page limits and server logs, then try again.',503);
}
