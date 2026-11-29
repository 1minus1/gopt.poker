<?php
require_once __DIR__.'/live-record-lib.php';
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
 $method=$_SERVER['REQUEST_METHOD']??'GET';
 $token=$_SERVER['HTTP_X_GOPT_RECORDER']??'';
 if(strlen($token)>128)throw new GoptHistoryException('Invalid recorder session.');
 if($method==='GET'){gopt_send_json(200,gopt_live_record_status($token));exit;}
 if($method!=='POST'){gopt_method_not_allowed(['GET','POST']);exit;}
 if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')throw new GoptHistoryException('Send a JSON recording.',415);
 if(($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='cross-site')throw new GoptHistoryException('Use Record on this site.',403);
 $scheme=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'?'https':'http';
 if(isset($_SERVER['HTTP_ORIGIN'])&&rtrim($_SERVER['HTTP_ORIGIN'],'/')!==$scheme.'://'.($_SERVER['HTTP_HOST']??''))throw new GoptHistoryException('Use Record on this site.',403);
 $raw=file_get_contents('php://input',false,null,0,64001);if(strlen($raw)>64000)throw new GoptHistoryException('Recording is too large.',413);
 $body=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($body))throw new GoptHistoryException('Invalid recording.');
 gopt_send_json(200,gopt_live_record_operation($body,$token));
}catch(Throwable $e){gopt_send_json($e instanceof GoptHistoryException?$e->statusCode:503,['error'=>$e instanceof GoptHistoryException?$e->getMessage():'Live recording is temporarily unavailable.']);}
